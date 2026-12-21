import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    currentOverBowlerId,
    currentOverDeliveriesFromLog,
    previousOverBowlerId,
} from '@/scoring/clientFigures';
import { generateClientUuid } from '@/scoring/deliveryLog';
import { countingDeliveriesFromList, deriveState } from '@/scoring/deriveState';
import { mergeDeliveryLog } from '@/scoring/mergeDeliveryLog';
import { createSyncQueue } from '@/scoring/syncQueue';
import type {
    BattingBlockMap,
    Delivery,
    Player,
    SyncAction,
} from '@/scoring/types';
import { FLUSH_INTERVAL_MS } from '../constants';
import {
    createSender,
    seedBlocks,
    seedLog,
    serverBlocksToMap,
} from '../syncHelpers';
import type { FailedAction, ScoringPageProps, ScoringState } from '../types';

export function useScoringEngine(props: ScoringPageProps) {
    const { innings, fixture } = props;
    const sync = useMemo(() => createSyncQueue(innings.id), [innings.id]);
    const sender = useMemo(() => createSender(innings.id), [innings.id]);
    const fixtureConfig = useMemo(
        () => ({
            overs: fixture.overs,
            balls_per_over: fixture.balls_per_over,
        }),
        [fixture.overs, fixture.balls_per_over],
    );

    const [deliveries, setDeliveries] = useState<Delivery[]>(() =>
        seedLog(sync, props.deliveries),
    );
    const [blockMap, setBlockMap] = useState<BattingBlockMap>(() =>
        seedBlocks(sync, props.battingBlocks, props.usingGuestBatters),
    );
    const [extraBatters, setExtraBatters] = useState<Player[]>([]);
    const [isComplete, setIsComplete] = useState(props.state.is_complete);
    const [pendingCount, setPendingCount] = useState(
        () => sync.pending().length,
    );
    const [isOnline, setIsOnline] = useState(
        () => typeof navigator !== 'undefined' && navigator.onLine,
    );
    const [isFlushing, setIsFlushing] = useState(false);
    const [failedAction, setFailedAction] = useState<FailedAction | null>(null);
    const [showErrorReview, setShowErrorReview] = useState(false);
    const [showCompleteWarning, setShowCompleteWarning] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const flushBlockedRef = useRef(false);
    const flushingRef = useRef(false);
    const lastUndoneDeliveryRef = useRef<Delivery | undefined>(undefined);

    const derived = deriveState(deliveries, fixtureConfig, 'ours');

    const state: ScoringState = {
        ...derived,
        is_complete: isComplete,
    };

    const oversDisplay = useMemo(() => {
        const countingBalls = countingDeliveriesFromList(
            deliveries,
            fixtureConfig,
        );
        const completedOvers = Math.floor(
            countingBalls / fixture.balls_per_over,
        );
        const ballsInCurrentOver = countingBalls % fixture.balls_per_over;

        return `${completedOvers}.${ballsInCurrentOver}`;
    }, [deliveries, fixtureConfig, fixture.balls_per_over]);

    const currentOverDeliveries = currentOverDeliveriesFromLog(
        deliveries,
        fixtureConfig,
    );

    useEffect(() => {
        if (!props.usingGuestBatters || props.battingBlocks.length < 4) {
            return;
        }

        const map = serverBlocksToMap(props.battingBlocks);

        if (Object.keys(map).length < 4) {
            return;
        }

        const localMatchesServer = [1, 2, 3, 4].every((blockNumber) => {
            const local = blockMap[blockNumber];
            const server = map[blockNumber];

            return (
                local !== undefined &&
                server !== undefined &&
                local.player_a_id === server.player_a_id &&
                local.player_b_id === server.player_b_id
            );
        });

        if (localMatchesServer) {
            return;
        }

        sync.writeBlocks(map);
        setBlockMap(map);
    }, [props.usingGuestBatters, props.battingBlocks, sync, blockMap]);

    const currentOverBowlerIdValue = currentOverBowlerId(
        deliveries,
        fixtureConfig,
    );
    const previousOverBowlerIdValue = previousOverBowlerId(
        deliveries,
        fixtureConfig,
    );

    const refreshFromSync = useCallback(() => {
        setDeliveries([...sync.readLog()]);
        setBlockMap({ ...sync.readBlocks() });
        setPendingCount(sync.pending().length);
    }, [sync]);

    const reconcile = useCallback(() => {
        router.reload({
            only: [
                'state',
                'deliveries',
                'battingBlocks',
                'battingPlayers',
                'bowlingPlayers',
                'lastStrikerId',
                'currentOverBowlerId',
                'previousOverBowlerId',
            ],
            onSuccess: (page) => {
                const nextProps = page.props as unknown as ScoringPageProps;

                if (sync.pending().length > 0) {
                    return;
                }

                setIsComplete(nextProps.state.is_complete);

                if (nextProps.deliveries !== undefined) {
                    const log = mergeDeliveryLog(
                        nextProps.deliveries,
                        sync.readLog(),
                        sync.pending(),
                    );
                    sync.writeLog(log);
                    setDeliveries(log);
                }

                if (sync.pending().length === 0) {
                    const map = serverBlocksToMap(nextProps.battingBlocks);
                    sync.writeBlocks(map);
                    setBlockMap(map);
                }
            },
        });
    }, [sync]);

    const runFlush = useCallback(async () => {
        if (
            flushBlockedRef.current ||
            flushingRef.current ||
            sync.pending().length === 0
        ) {
            return;
        }

        flushingRef.current = true;
        setIsFlushing(true);

        const nextAction = sync.peek();

        if (nextAction === null) {
            flushingRef.current = false;
            setIsFlushing(false);

            return;
        }

        try {
            const result = await sync.flush(sender);

            refreshFromSync();

            if (result.players !== undefined && result.players.length > 0) {
                setExtraBatters((current) => {
                    const byId = new Map(
                        current.map((player) => [player.id, player]),
                    );

                    for (const player of result.players ?? []) {
                        byId.set(player.id, player);
                    }

                    return [...byId.values()];
                });
            }

            if (result.error?.type === 'validation') {
                flushBlockedRef.current = true;

                setFailedAction({
                    action: nextAction,
                    message: result.error.message,
                    undoneDelivery:
                        nextAction.type === 'undo'
                            ? lastUndoneDeliveryRef.current
                            : undefined,
                });

                return;
            }

            if (result.error?.type === 'network') {
                return;
            }

            if (sync.pending().length === 0) {
                reconcile();
            }
        } finally {
            flushingRef.current = false;
            setIsFlushing(false);
        }
    }, [reconcile, refreshFromSync, sender, sync]);

    useEffect(() => {
        const handleOnline = () => setIsOnline(true);
        const handleOffline = () => setIsOnline(false);

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    useEffect(() => {
        if (failedAction !== null) {
            return;
        }

        void runFlush();

        const intervalId = window.setInterval(() => {
            void runFlush();
        }, FLUSH_INTERVAL_MS);

        const handleOnline = () => {
            void runFlush();
        };

        window.addEventListener('online', handleOnline);

        return () => {
            window.clearInterval(intervalId);
            window.removeEventListener('online', handleOnline);
        };
    }, [failedAction, runFlush]);

    const ensureReadyToComplete = (): boolean => {
        if (failedAction !== null || pendingCount > 0 || isFlushing) {
            setShowCompleteWarning(true);

            return false;
        }

        return true;
    };

    const endInnings = async () => {
        if (submitting) {
            return;
        }

        await runFlush();

        if (!ensureReadyToComplete()) {
            return;
        }

        setSubmitting(true);

        router.post(
            `/innings/${innings.id}/complete`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setIsComplete(true),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const reopenInnings = () => {
        if (submitting) {
            return;
        }

        setSubmitting(true);

        router.post(
            `/innings/${innings.id}/reopen`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setIsComplete(false),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const discardFailedAction = () => {
        if (failedAction === null) {
            return;
        }

        const log = sync.readLog();

        if (failedAction.action.type === 'record') {
            sync.writeLog(
                log.filter(
                    (delivery) =>
                        delivery.client_uuid !==
                        failedAction.action.client_uuid,
                ),
            );
        } else if (failedAction.action.type === 'store_block') {
            const blocks = { ...sync.readBlocks() };
            const blockNumber = failedAction.action.payload?.block_number;

            if (blockNumber !== undefined) {
                delete blocks[blockNumber];
                sync.writeBlocks(blocks);
            }
        } else if (failedAction.undoneDelivery !== undefined) {
            sync.writeLog([...log, failedAction.undoneDelivery]);
        }

        refreshFromSync();
        flushBlockedRef.current = false;
        setFailedAction(null);
        setShowErrorReview(false);
        void runFlush();
    };

    const retryFailedAction = () => {
        if (failedAction === null) {
            return;
        }

        if (
            failedAction.action.type !== 'record' &&
            failedAction.action.type !== 'store_block'
        ) {
            return;
        }

        const payload = failedAction.action.payload;

        discardFailedAction();

        if (payload !== undefined) {
            sync.enqueue({
                type: failedAction.action.type,
                client_uuid: generateClientUuid(),
                payload,
            } as SyncAction);

            refreshFromSync();
            void runFlush();
        }
    };

    const failedActionSummary = (): string => {
        if (failedAction === null) {
            return '';
        }

        if (
            failedAction.action.type === 'record' &&
            failedAction.action.payload !== undefined
        ) {
            const payload = failedAction.action.payload;
            const parts = [`${payload.runs} run(s)`];

            if (payload.is_out) {
                parts.push('OUT');
            }

            if (payload.extra_type) {
                parts.push(payload.extra_type.replace('_', ' '));
            }

            return parts.join(' · ');
        }

        if (failedAction.action.type === 'store_block') {
            const payload = failedAction.action.payload;

            return payload
                ? `Block ${payload.block_number} batsmen`
                : 'Batting block';
        }

        return 'Undo last ball';
    };

    return {
        innings,
        fixture,
        fixtureConfig,
        sync,
        deliveries,
        blockMap,
        extraBatters,
        state,
        oversDisplay,
        currentOverDeliveries,
        currentOverBowlerIdValue,
        previousOverBowlerIdValue,
        isComplete,
        pendingCount,
        isOnline,
        isFlushing,
        failedAction,
        showErrorReview,
        setShowErrorReview,
        showCompleteWarning,
        setShowCompleteWarning,
        submitting,
        lastUndoneDeliveryRef,
        refreshFromSync,
        runFlush,
        endInnings,
        reopenInnings,
        discardFailedAction,
        retryFailedAction,
        failedActionSummary,
    };
}
