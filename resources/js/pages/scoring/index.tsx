import { Head, router, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import MatchHomeButton from '@/components/match-home-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import {
    battingFiguresFromLog,
    bowlingFiguresFromLog,
    currentOverBowlerId,
    currentOverDeliveriesFromLog,
    previousOverBowlerId,
    type OverStripDelivery,
} from '@/scoring/clientFigures';
import { displayPlayerName } from '@/scoring/displayPlayerName';
import { generateClientUuid } from '@/scoring/deliveryLog';
import { countingDeliveriesFromList, deriveState } from '@/scoring/deriveState';
import {
    mergeDeliveryLog,
    type ServerDelivery,
} from '@/scoring/mergeDeliveryLog';
import {
    EMPTY_SELECT_VALUE,
    GUEST_SELECT_VALUE,
    bowlerSelectValue,
    battingBlockReady,
    canRecordDelivery,
    guestBowlerSlotForOver,
    isBowlerReady,
    isScoringEnabled,
    isStrikerReady,
    resolveBowlerForCurrentOver,
    scoringSetupHint,
    shouldClearBowlerAfterUndo,
    showBowlerPicker,
    showStrikerPicker,
} from '@/scoring/scorerSelection';
import { createSyncQueue } from '@/scoring/syncQueue';
import type {
    BattingBlockMap,
    Delivery,
    ExtraType,
    Player,
    RecordPayload,
    Sender,
    SyncAction,
} from '@/scoring/types';

const BLOCK_CHECKPOINT_OVERS = [4, 7, 10] as const;
const FLUSH_INTERVAL_MS = 5000;

type ScoringState = {
    over_no: number;
    balls_bowled_this_over: number;
    balls_per_over: number;
    is_last_over: boolean;
    total_runs: number;
    wickets: number;
    is_complete: boolean;
    balls_remaining: number;
    current_block_number: number | null;
};

type ServerBattingBlock = {
    block_number: number;
    player_a_id: number | null;
    player_b_id: number | null;
};

type PageProps = {
    innings: {
        id: number;
        batting_team_id: number | null;
        sequence: number;
    };
    fixture: {
        id: number;
        match_label: string;
        overs: number;
        balls_per_over: number;
    };
    battingSideName: string;
    bowlingSideName: string;
    battingPlayers: Player[];
    bowlingPlayers: Player[];
    usingGuestBatters: boolean;
    usingGuestBowlers: boolean;
    players: Player[];
    state: ScoringState;
    deliveries?: ServerDelivery[];
    lastStrikerId: number | null;
    currentOverBowlerId: number | null;
    previousOverBowlerId: number | null;
    battingBlocks: ServerBattingBlock[];
};

type FailedAction = {
    action: SyncAction;
    message?: string;
    undoneDelivery?: Delivery;
};

type BlockSlot = {
    mode: 'roster' | 'guest';
    playerId: number | null;
    guestName: string;
};

function emptyBlockSlot(): BlockSlot {
    return {
        mode: 'roster',
        playerId: null,
        guestName: '',
    };
}

function getCsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

function seedLog(
    sync: ReturnType<typeof createSyncQueue>,
    serverDeliveries: ServerDelivery[] | undefined,
): Delivery[] {
    const log = mergeDeliveryLog(
        serverDeliveries,
        sync.readLog(),
        sync.pending(),
    );
    sync.writeLog(log);

    return log;
}

function serverBlocksToMap(blocks: ServerBattingBlock[]): BattingBlockMap {
    const map: BattingBlockMap = {};

    for (const block of blocks) {
        if (block.player_a_id !== null && block.player_b_id !== null) {
            map[block.block_number] = {
                player_a_id: block.player_a_id,
                player_b_id: block.player_b_id,
            };
        }
    }

    return map;
}

function seedBlocks(
    sync: ReturnType<typeof createSyncQueue>,
    serverBlocks: ServerBattingBlock[] | undefined,
    preferServer = false,
): BattingBlockMap {
    const stored = sync.readBlocks();
    const hasPendingBlocks = sync
        .pending()
        .some((action) => action.type === 'store_block');
    const serverMap =
        serverBlocks !== undefined
            ? serverBlocksToMap(serverBlocks)
            : ({} as BattingBlockMap);
    const serverCount = Object.keys(serverMap).length;

    // Guest auto-fill (and any fuller server state) wins over a stale empty local cache.
    if (
        preferServer &&
        serverCount > 0 &&
        !hasPendingBlocks &&
        serverCount >= Object.keys(stored).length
    ) {
        sync.writeBlocks(serverMap);

        return serverMap;
    }

    if (Object.keys(stored).length > 0 || hasPendingBlocks) {
        return stored;
    }

    if (serverCount > 0) {
        sync.writeBlocks(serverMap);

        return serverMap;
    }

    return stored;
}

function playersForBlock(
    block: BattingBlockMap[number] | undefined,
    selectedPlayers: Player[],
): Player[] {
    if (block === undefined) {
        return [];
    }

    const byId = new Map(
        selectedPlayers.map((player) => [player.id, player] as const),
    );
    const ordered = [
        byId.get(block.player_a_id),
        byId.get(block.player_b_id),
    ].filter((player): player is Player => player !== undefined);

    return ordered;
}

function createSender(inningsId: number): Sender {
    return async (action) => {
        const csrf = getCsrfToken();
        let url = `/innings/${inningsId}/undo`;
        let body = JSON.stringify({});

        if (action.type === 'record') {
            url = `/innings/${inningsId}/deliveries`;
            body = JSON.stringify({
                ...action.payload,
                client_uuid: action.client_uuid,
            });
        }

        if (action.type === 'store_block') {
            url = `/innings/${inningsId}/blocks`;
            body = JSON.stringify({
                ...action.payload,
                client_uuid: action.client_uuid,
            });
        }

        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf,
                },
                body,
            });

            if (response.ok) {
                if (action.type === 'store_block') {
                    try {
                        const data = (await response.json()) as {
                            block?: {
                                block_number: number;
                                player_a_id: number;
                                player_b_id: number;
                            };
                            players?: Player[];
                        };

                        return {
                            ok: true as const,
                            block: data.block,
                            players: data.players,
                        };
                    } catch {
                        return { ok: true as const };
                    }
                }

                return { ok: true as const };
            }

            if (response.status === 422) {
                const data = (await response.json()) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                };
                const message =
                    data.message ??
                    Object.values(data.errors ?? {})
                        .flat()
                        .join(' ');

                return {
                    ok: false as const,
                    reason: 'validation',
                    message: message || 'Validation failed',
                };
            }

            if (response.status >= 400 && response.status < 500) {
                return {
                    ok: false as const,
                    reason: 'validation',
                    message: `Request rejected (${response.status})`,
                };
            }

            return {
                ok: false as const,
                reason: 'network',
                message: `HTTP ${response.status}`,
            };
        } catch (error) {
            return {
                ok: false as const,
                reason: 'network',
                message:
                    error instanceof Error ? error.message : 'Network error',
            };
        }
    };
}

function OverStrip({ deliveries }: { deliveries: OverStripDelivery[] }) {
    if (deliveries.length === 0) {
        return (
            <p className="text-muted-foreground text-sm">
                No balls this over yet
            </p>
        );
    }

    return (
        <div className="flex gap-2 overflow-x-auto py-1">
            {deliveries.map((delivery) => (
                <div
                    key={delivery.key}
                    className={cn(
                        'relative flex size-11 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white',
                        delivery.runs < 0 && 'bg-red-600',
                        delivery.runs > 0 && 'bg-green-600',
                        delivery.runs === 0 && 'bg-muted-foreground',
                    )}
                >
                    {delivery.runs}
                    {delivery.extra_type && (
                        <span className="bg-background text-foreground absolute -top-1 -right-1 rounded px-0.5 text-[10px] leading-none font-semibold">
                            {delivery.extra_type === 'wide' ? 'wd' : 'nb'}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}

function SyncIndicator({
    pendingCount,
    isOnline,
    isFlushing,
    failedAction,
    onReview,
}: {
    pendingCount: number;
    isOnline: boolean;
    isFlushing: boolean;
    failedAction: FailedAction | null;
    onReview: () => void;
}) {
    if (failedAction !== null) {
        return (
            <button
                type="button"
                onClick={onReview}
                className="inline-flex items-center gap-1.5 rounded-full border border-red-500/40 bg-red-500/10 px-2.5 py-1 text-xs font-medium text-red-700 dark:text-red-300"
            >
                <span className="size-1.5 shrink-0 rounded-full bg-red-500" />
                Sync error
            </button>
        );
    }

    const inFlight = pendingCount > 0 || isFlushing;
    let label = 'Synced';

    if (!isOnline && pendingCount > 0) {
        label = `Offline (${pendingCount})`;
    } else if (inFlight) {
        label = pendingCount > 0 ? `Saving (${pendingCount})` : 'Saving…';
    }

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium',
                inFlight
                    ? 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200'
                    : 'border-green-500/40 bg-green-500/10 text-green-800 dark:text-green-200',
            )}
        >
            <span
                className={cn(
                    'size-1.5 shrink-0 rounded-full',
                    inFlight ? 'bg-amber-500' : 'bg-green-500',
                )}
            />
            {label}
        </span>
    );
}

function CricketBatIcon({ className }: { className?: string }) {
    return (
        <svg
            className={cn(
                'inline-block h-[1em] w-[1em] shrink-0 text-green-600 dark:text-green-500',
                className,
            )}
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 64 80"
            fill="currentColor"
            aria-hidden="true"
        >
            <path d="M44.55,15.65h0l3.8,3.8h0L60.25,7.55h0a.69.69,0,0,0,1,0l1.39-1.39a.69.69,0,0,0,0-1l-3.8-3.8a.69.69,0,0,0-1,0L56.45,2.77a.69.69,0,0,0,0,1h0Z" />
            <path d="M35.6,30.25l4.08,4.08,8.58-8.58-.89-.89a3.12,3.12,0,0,1-.63-3.52l-4.07-4.07a3.12,3.12,0,0,1-3.52-.63l-.89-.89-2.44,2.44Z" />
            <polygon points="33.65 20.35 31.15 22.85 30.98 32 36.49 37.51 38.17 35.83 33.45 31.11 33.65 20.35" />
            <path d="M28.83,32.87,29,25,1.17,52.83a24.23,24.23,0,0,0,4.3,5.7,24.23,24.23,0,0,0,5.7,4.3L35,39Z" />
        </svg>
    );
}

function CricketBallIcon({ className }: { className?: string }) {
    return (
        <svg
            className={cn(
                'inline-block h-[1em] w-[1em] shrink-0 text-red-800 dark:text-red-700',
                className,
            )}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <circle cx="12" cy="12" r="9" fill="currentColor" stroke="none" />
            <path
                d="M7.5 4.2 A9 9 0 0 1 7.5 19.8"
                stroke="#fff"
                strokeWidth="1.2"
                fill="none"
            />
            <path
                d="M6.6 6.2 l1.3 .5 M6.1 8.4 l1.4 .3 M6 10.7 l1.4 .1 M6 13.3 l1.4 -.1 M6.1 15.6 l1.4 -.3 M6.6 17.8 l1.3 -.5"
                stroke="#fff"
                strokeWidth="0.9"
            />
        </svg>
    );
}

export default function ScoringIndex(props: PageProps) {
    const {
        innings,
        fixture,
        battingSideName,
        bowlingSideName,
        battingPlayers,
        bowlingPlayers,
        usingGuestBatters,
        usingGuestBowlers,
    } = props;
    const { auth } = usePage().props;
    const isSuperAdmin = auth.user?.role === 'super_admin';
    const canReopenInnings = isSuperAdmin;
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
    const [extraBowlers, setExtraBowlers] = useState<Player[]>([]);
    const [bowlerMode, setBowlerMode] = useState<'roster' | 'guest'>('roster');
    const [bowlerGuestName, setBowlerGuestName] = useState('');
    const [resolvingGuestBowler, setResolvingGuestBowler] = useState(false);
    const [blockSlots, setBlockSlots] = useState<[BlockSlot, BlockSlot]>([
        emptyBlockSlot(),
        emptyBlockSlot(),
    ]);
    const [blockEditOpen, setBlockEditOpen] = useState(false);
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
    const knownBatters = useMemo(() => {
        const byId = new Map<number, Player>();

        for (const player of battingPlayers) {
            byId.set(player.id, player);
        }

        for (const player of extraBatters) {
            byId.set(player.id, player);
        }

        return [...byId.values()];
    }, [battingPlayers, extraBatters]);

    const rosterBatters = useMemo(
        () =>
            usingGuestBatters
                ? knownBatters.filter((player) => player.deleted !== true)
                : knownBatters.filter(
                      (player) =>
                          player.is_guest !== true && player.deleted !== true,
                  ),
        [knownBatters, usingGuestBatters],
    );

    const currentBlockNumber = state.current_block_number ?? 1;
    const currentBlockEntry = blockMap[currentBlockNumber];
    const currentBlockPlayers = useMemo(
        () =>
            playersForBlock(currentBlockEntry, knownBatters).filter(
                (player) => player.deleted !== true,
            ),
        [currentBlockEntry, knownBatters],
    );

    useEffect(() => {
        if (!usingGuestBatters || props.battingBlocks.length < 4) {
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
    }, [usingGuestBatters, props.battingBlocks, sync, blockMap]);

    const battingFigures = battingFiguresFromLog(
        deliveries,
        fixtureConfig,
        knownBatters,
        blockMap,
    );
    const currentOverBowlerIdValue = currentOverBowlerId(
        deliveries,
        fixtureConfig,
    );
    const previousOverBowlerIdValue = previousOverBowlerId(
        deliveries,
        fixtureConfig,
    );
    const knownBowlers = useMemo(() => {
        const byId = new Map<number, Player>();

        for (const player of bowlingPlayers) {
            byId.set(player.id, player);
        }

        for (const player of extraBowlers) {
            byId.set(player.id, player);
        }

        return [...byId.values()];
    }, [bowlingPlayers, extraBowlers]);

    const rosterBowlers = useMemo(
        () =>
            usingGuestBowlers
                ? knownBowlers.filter((player) => player.deleted !== true)
                : knownBowlers.filter(
                      (player) =>
                          player.is_guest !== true && player.deleted !== true,
                  ),
        [knownBowlers, usingGuestBowlers],
    );

    const bowlingFigures = bowlingFiguresFromLog(
        deliveries,
        fixtureConfig,
        knownBowlers,
    );

    const [strikerId, setStrikerId] = useState<number | null>(null);
    const [bowlerId, setBowlerId] = useState<number | null>(
        currentOverBowlerIdValue,
    );
    const [bowlerChosenOverNo, setBowlerChosenOverNo] = useState<number | null>(
        currentOverBowlerIdValue !== null ? state.over_no : null,
    );
    const [bowlerSelectResetKey, setBowlerSelectResetKey] = useState(0);
    const [activeExtra, setActiveExtra] = useState<ExtraType | null>(null);
    const [showOutOptions, setShowOutOptions] = useState(false);
    const [moreRuns, setMoreRuns] = useState('');
    const [acknowledgedCheckpointOvers, setAcknowledgedCheckpointOvers] =
        useState<number[]>([]);

    useEffect(() => {
        if (currentBlockPlayers.length === 0) {
            setStrikerId(null);

            return;
        }

        setStrikerId((current) => {
            if (current === null) {
                return null;
            }

            const blockIds = currentBlockPlayers.map((player) => player.id);

            return blockIds.includes(current) ? current : null;
        });
    }, [currentBlockPlayers]);

    useEffect(() => {
        if (currentOverBowlerIdValue === null) {
            return;
        }

        setBowlerId(currentOverBowlerIdValue);
        setBowlerChosenOverNo(state.over_no);

        const known = [...bowlingPlayers, ...extraBowlers].find(
            (player) => player.id === currentOverBowlerIdValue,
        );

        if (known?.is_guest) {
            setBowlerMode('guest');
            setBowlerGuestName(known.name === 'Guest' ? '' : known.name);
        } else {
            setBowlerMode('roster');
            setBowlerGuestName('');
        }
    }, [currentOverBowlerIdValue, state.over_no, bowlingPlayers, extraBowlers]);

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
                const nextProps = page.props as unknown as PageProps;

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

    const usedInOtherBlocks = useMemo(() => {
        const ids = new Set<number>();

        for (const [blockNumber, entry] of Object.entries(blockMap)) {
            if (Number(blockNumber) === currentBlockNumber) {
                continue;
            }

            ids.add(entry.player_a_id);
            ids.add(entry.player_b_id);
        }

        return ids;
    }, [blockMap, currentBlockNumber]);

    const availableRosterForBlock = rosterBatters.filter(
        (player) => !usedInOtherBlocks.has(player.id),
    );

    const slotAReady =
        blockSlots[0].mode === 'guest' || blockSlots[0].playerId !== null;
    const slotBReady =
        blockSlots[1].mode === 'guest' || blockSlots[1].playerId !== null;
    const sameRosterTwice =
        blockSlots[0].mode === 'roster' &&
        blockSlots[1].mode === 'roster' &&
        blockSlots[0].playerId !== null &&
        blockSlots[0].playerId === blockSlots[1].playerId;
    const canPickBlockPair = slotAReady && slotBReady && !sameRosterTwice;

    const blockRequiredActive =
        !state.is_complete &&
        !battingBlockReady({
            usingGuestBatters,
            blockPlayerCount: currentBlockPlayers.length,
        });

    const blockSelectionOpen = blockRequiredActive || blockEditOpen;

    const showEditBatsmenControl =
        !usingGuestBatters &&
        !state.is_complete &&
        currentBlockEntry !== undefined &&
        !blockRequiredActive;

    const blockCheckpointActive =
        !usingGuestBatters &&
        BLOCK_CHECKPOINT_OVERS.includes(
            state.over_no as (typeof BLOCK_CHECKPOINT_OVERS)[number],
        ) &&
        state.balls_bowled_this_over === 0 &&
        !acknowledgedCheckpointOvers.includes(state.over_no) &&
        currentBlockEntry !== undefined;

    const acknowledgeBlockCheckpoint = () => {
        setAcknowledgedCheckpointOvers((current) =>
            current.includes(state.over_no)
                ? current
                : [...current, state.over_no],
        );
    };

    const updateBlockSlot = (index: 0 | 1, next: Partial<BlockSlot>) => {
        setBlockSlots((current) => {
            const updated: [BlockSlot, BlockSlot] = [
                { ...current[0] },
                { ...current[1] },
            ];
            updated[index] = { ...updated[index], ...next };

            return updated;
        });
    };

    const confirmBlockSelection = () => {
        if (!canPickBlockPair) {
            return;
        }

        const [slotA, slotB] = blockSlots;
        const hasGuest = slotA.mode === 'guest' || slotB.mode === 'guest';

        sync.enqueue({
            type: 'store_block',
            client_uuid: generateClientUuid(),
            payload: {
                block_number: currentBlockNumber,
                player_a_id: slotA.mode === 'roster' ? slotA.playerId : null,
                player_b_id: slotB.mode === 'roster' ? slotB.playerId : null,
                player_a_guest: slotA.mode === 'guest',
                player_b_guest: slotB.mode === 'guest',
                player_a_guest_name:
                    slotA.mode === 'guest'
                        ? slotA.guestName.trim() || 'Guest'
                        : null,
                player_b_guest_name:
                    slotB.mode === 'guest'
                        ? slotB.guestName.trim() || 'Guest'
                        : null,
            },
        });

        if (!hasGuest) {
            refreshFromSync();
        }

        setBlockSlots([emptyBlockSlot(), emptyBlockSlot()]);
        setBlockEditOpen(false);
        setStrikerId(null);
        void runFlush();
    };

    const openBlockEdit = () => {
        if (currentBlockEntry === undefined) {
            return;
        }

        const toSlot = (playerId: number): BlockSlot => {
            const player = knownBatters.find((entry) => entry.id === playerId);

            if (player?.is_guest) {
                return {
                    mode: 'guest',
                    playerId: null,
                    guestName: player.name === 'Guest' ? '' : player.name,
                };
            }

            return {
                mode: 'roster',
                playerId,
                guestName: '',
            };
        };

        setBlockSlots([
            toSlot(currentBlockEntry.player_a_id),
            toSlot(currentBlockEntry.player_b_id),
        ]);
        setBlockEditOpen(true);
    };

    const blockPlayerIds = currentBlockPlayers.map((player) => player.id);
    const bowlerForCurrentOver = useMemo(
        () =>
            resolveBowlerForCurrentOver({
                bowlerFromLog: currentOverBowlerIdValue,
                chosenBowlerId: bowlerId,
                chosenForOverNo: bowlerChosenOverNo,
                overNo: state.over_no,
            }),
        [currentOverBowlerIdValue, bowlerId, bowlerChosenOverNo, state.over_no],
    );
    const strikerReady = isStrikerReady(strikerId, blockPlayerIds);
    const bowlerReady = isBowlerReady({
        usingGuestBowlers,
        bowlerForCurrentOver,
        bowlerMode,
    });
    const inputsLocked = state.is_complete || state.balls_remaining === 0;
    const scoringEnabled = isScoringEnabled({
        inputsLocked,
        failedAction: failedAction !== null,
        blockRequiredActive,
        resolvingGuestBowler,
        strikerReady,
        bowlerReady,
    });

    useEffect(() => {
        if (!usingGuestBatters || inputsLocked || blockRequiredActive) {
            return;
        }

        if (currentBlockPlayers.length === 0) {
            return;
        }

        setStrikerId((current) => {
            if (current !== null && blockPlayerIds.includes(current)) {
                return current;
            }

            return currentBlockPlayers[0].id;
        });
    }, [
        usingGuestBatters,
        inputsLocked,
        blockRequiredActive,
        currentBlockPlayers,
        blockPlayerIds,
    ]);

    useEffect(() => {
        if (!usingGuestBowlers || inputsLocked) {
            return;
        }

        if (state.balls_bowled_this_over > 0) {
            return;
        }

        if (currentOverBowlerIdValue !== null) {
            return;
        }

        if (rosterBowlers.length === 0) {
            return;
        }

        const slotIndex = guestBowlerSlotForOver(
            state.over_no,
            rosterBowlers.length,
        );
        const slot = rosterBowlers[slotIndex];

        if (slot === undefined) {
            return;
        }

        setBowlerMode('roster');
        setBowlerGuestName('');
        setBowlerId(slot.id);
        setBowlerChosenOverNo(state.over_no);
    }, [
        usingGuestBowlers,
        inputsLocked,
        state.balls_bowled_this_over,
        state.over_no,
        currentOverBowlerIdValue,
        rosterBowlers,
    ]);

    const showStrikerPickerUi = showStrikerPicker({
        usingGuestBatters,
        blockRequiredActive,
        blockPlayerCount: currentBlockPlayers.length,
    });
    const showBowlerPickerUi = showBowlerPicker({ usingGuestBowlers });
    const strikerPickRequired =
        showStrikerPickerUi && !inputsLocked && !strikerReady;
    const setupHint = scoringSetupHint({
        showStrikerPicker: showStrikerPickerUi,
        showBowlerPicker: showBowlerPickerUi,
        strikerReady,
        bowlerReady,
    });
    const currentBowler = knownBowlers.find(
        (player) => player.id === bowlerForCurrentOver,
    );

    const eligibleBowlers =
        state.balls_bowled_this_over === 0
            ? rosterBowlers.filter(
                  (player) => player.id !== previousOverBowlerIdValue,
              )
            : rosterBowlers;

    const ensureGuestBowler = async (): Promise<number | null> => {
        if (bowlerMode !== 'guest') {
            return bowlerForCurrentOver;
        }

        if (bowlerForCurrentOver !== null) {
            return bowlerForCurrentOver;
        }

        setResolvingGuestBowler(true);

        try {
            const csrf = getCsrfToken();
            const response = await fetch(
                `/innings/${innings.id}/guest-bowler`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        name: bowlerGuestName.trim() || 'Guest',
                    }),
                },
            );

            if (!response.ok) {
                return null;
            }

            const data = (await response.json()) as {
                player: Player;
            };

            setExtraBowlers((current) => {
                const byId = new Map(
                    current.map((player) => [player.id, player]),
                );
                byId.set(data.player.id, {
                    ...data.player,
                    is_guest: true,
                });

                return [...byId.values()];
            });
            setBowlerId(data.player.id);
            setBowlerChosenOverNo(state.over_no);

            return data.player.id;
        } catch {
            return null;
        } finally {
            setResolvingGuestBowler(false);
        }
    };

    const recordDelivery = async (payload: {
        runs: number;
        is_out: boolean;
        extra_type?: ExtraType | null;
    }) => {
        if (
            !canRecordDelivery({
                inputsLocked,
                failedAction: failedAction !== null,
                blockRequiredActive,
                strikerId,
                blockPlayerIds,
                usingGuestBowlers,
                bowlerMode,
                bowlerForCurrentOver,
            })
        ) {
            return;
        }

        let resolvedBowlerId = bowlerForCurrentOver;

        if (bowlerMode === 'guest' && resolvedBowlerId === null) {
            resolvedBowlerId = await ensureGuestBowler();
        }

        if (resolvedBowlerId === null) {
            return;
        }

        const clientUuid = generateClientUuid();
        const recordPayload: RecordPayload = {
            striker_id: strikerId,
            bowler_id: resolvedBowlerId,
            runs: payload.runs,
            is_out: payload.is_out,
            extra_type: payload.extra_type ?? null,
        };

        sync.enqueue({
            type: 'record',
            client_uuid: clientUuid,
            payload: recordPayload,
        });

        refreshFromSync();
        setStrikerId(null);

        setActiveExtra(null);
        setShowOutOptions(false);
        void runFlush();
    };

    const recordRun = (runs: number) => {
        void recordDelivery({
            runs,
            is_out: false,
            extra_type: activeExtra,
        });
    };

    const recordOut = (runs: number) => {
        void recordDelivery({
            runs,
            is_out: true,
            extra_type: null,
        });
    };

    const recordMoreRuns = () => {
        const runs = Number(moreRuns);

        if (Number.isNaN(runs) || runs < -5 || runs > 20) {
            return;
        }

        recordRun(runs);
        setMoreRuns('');
    };

    const undoLast = () => {
        const logBefore = sync.readLog();
        lastUndoneDeliveryRef.current = logBefore.at(-1);

        sync.enqueue({
            type: 'undo',
            client_uuid: generateClientUuid(),
        });

        refreshFromSync();
        setStrikerId(null);

        const logAfter = sync.readLog();
        const afterUndo = deriveState(logAfter, fixtureConfig, 'ours');
        const bowlerFromLog = currentOverBowlerId(logAfter, fixtureConfig);

        if (
            shouldClearBowlerAfterUndo({
                ballsBowledThisOver: afterUndo.balls_bowled_this_over,
                bowlerFromLog,
            })
        ) {
            setBowlerId(null);
            setBowlerChosenOverNo(null);
            setBowlerMode('roster');
            setBowlerGuestName('');
            setBowlerSelectResetKey((current) => current + 1);
        }

        void runFlush();
    };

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

    const toggleExtra = (extra: ExtraType) => {
        setActiveExtra((current) => (current === extra ? null : extra));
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

    useEffect(() => {
        if (blockRequiredActive) {
            setBlockSlots([emptyBlockSlot(), emptyBlockSlot()]);
            setBlockEditOpen(false);
        }
    }, [currentBlockNumber, blockRequiredActive]);

    useEffect(() => {
        setBlockEditOpen(false);
    }, [currentBlockNumber]);

    return (
        <>
            <Head title={`Score · ${fixture.match_label}`} />

            <MatchHomeButton fixtureId={fixture.id} />

            <Dialog
                open={blockSelectionOpen}
                onOpenChange={(open) => {
                    if (!open && !blockRequiredActive) {
                        setBlockEditOpen(false);
                        setBlockSlots([emptyBlockSlot(), emptyBlockSlot()]);
                    }
                }}
            >
                <DialogContent
                    className={
                        blockRequiredActive
                            ? '[&>button.absolute]:hidden'
                            : undefined
                    }
                    onInteractOutside={(event) => {
                        if (blockRequiredActive) {
                            event.preventDefault();
                        }
                    }}
                    onEscapeKeyDown={(event) => {
                        if (blockRequiredActive) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>
                            Choose batsmen for block {currentBlockNumber}
                        </DialogTitle>
                        <DialogDescription>
                            Each slot can be a squad player or a guest. Squad
                            players bat in one block only.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="-mx-1 max-h-[min(50dvh,22rem)] space-y-4 overflow-y-auto px-1">
                        {([0, 1] as const).map((slotIndex) => {
                            const slot = blockSlots[slotIndex];
                            const otherSlot =
                                blockSlots[slotIndex === 0 ? 1 : 0];
                            const selectValue =
                                slot.mode === 'guest'
                                    ? GUEST_SELECT_VALUE
                                    : slot.playerId !== null
                                      ? String(slot.playerId)
                                      : EMPTY_SELECT_VALUE;
                            const options = availableRosterForBlock.filter(
                                (player) =>
                                    !(
                                        otherSlot.mode === 'roster' &&
                                        otherSlot.playerId === player.id
                                    ),
                            );

                            return (
                                <div key={slotIndex} className="space-y-2">
                                    <Label htmlFor={`block-slot-${slotIndex}`}>
                                        Batsman {slotIndex === 0 ? 'A' : 'B'}
                                    </Label>
                                    <Select
                                        value={selectValue}
                                        onValueChange={(value) => {
                                            if (value === GUEST_SELECT_VALUE) {
                                                updateBlockSlot(slotIndex, {
                                                    mode: 'guest',
                                                    playerId: null,
                                                });

                                                return;
                                            }

                                            updateBlockSlot(slotIndex, {
                                                mode: 'roster',
                                                playerId: Number(value),
                                                guestName: '',
                                            });
                                        }}
                                    >
                                        <SelectTrigger
                                            id={`block-slot-${slotIndex}`}
                                            className="min-h-12 w-full"
                                        >
                                            <SelectValue placeholder="Select batsman" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                value={GUEST_SELECT_VALUE}
                                                className="italic"
                                            >
                                                Guest
                                            </SelectItem>
                                            {options.map((player) => (
                                                <SelectItem
                                                    key={player.id}
                                                    value={String(player.id)}
                                                >
                                                    {displayPlayerName(player)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {slot.mode === 'guest' && (
                                        <Input
                                            value={slot.guestName}
                                            onChange={(event) =>
                                                updateBlockSlot(slotIndex, {
                                                    guestName:
                                                        event.target.value,
                                                })
                                            }
                                            placeholder="Name (optional — defaults to Guest)"
                                            className="min-h-11"
                                        />
                                    )}
                                </div>
                            );
                        })}
                        {sameRosterTwice && (
                            <p className="text-destructive text-sm">
                                Choose two different batsmen for this block.
                            </p>
                        )}
                        {availableRosterForBlock.length === 0 &&
                            blockSlots.every(
                                (slot) => slot.mode !== 'guest',
                            ) && (
                                <p className="text-muted-foreground text-sm">
                                    No squad players left — pick Guest for one
                                    or both slots.
                                </p>
                            )}
                    </div>
                    <DialogFooter className="gap-2 sm:gap-2">
                        {!blockRequiredActive && (
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-12 flex-1"
                                onClick={() => {
                                    setBlockEditOpen(false);
                                    setBlockSlots([
                                        emptyBlockSlot(),
                                        emptyBlockSlot(),
                                    ]);
                                }}
                            >
                                Cancel
                            </Button>
                        )}
                        <Button
                            type="button"
                            className="min-h-12 flex-1"
                            disabled={!canPickBlockPair}
                            onClick={confirmBlockSelection}
                        >
                            {blockRequiredActive
                                ? 'Start block'
                                : 'Save batsmen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={blockCheckpointActive}>
                <DialogContent
                    className="[&>button.absolute]:hidden"
                    onInteractOutside={(event) => event.preventDefault()}
                    onEscapeKeyDown={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>Next batting block</DialogTitle>
                        {currentBlockPlayers.length >= 2 && (
                            <DialogDescription className="text-base">
                                Block {currentBlockNumber} —{' '}
                                {currentBlockPlayers
                                    .map((player) => displayPlayerName(player))
                                    .join(' & ')}
                            </DialogDescription>
                        )}
                    </DialogHeader>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            className="min-h-12 w-full"
                            onClick={acknowledgeBlockCheckpoint}
                        >
                            Continue
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={showErrorReview} onOpenChange={setShowErrorReview}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Sync error</DialogTitle>
                        <DialogDescription>
                            {failedAction?.message ??
                                'The server rejected this action.'}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm font-medium">
                        {failedActionSummary()}
                    </p>
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-12 flex-1"
                            onClick={discardFailedAction}
                        >
                            Discard local change
                        </Button>
                        {(failedAction?.action.type === 'record' ||
                            failedAction?.action.type === 'store_block') && (
                            <Button
                                type="button"
                                className="min-h-12 flex-1"
                                onClick={retryFailedAction}
                            >
                                Retry save
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={showCompleteWarning}
                onOpenChange={setShowCompleteWarning}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Still syncing</DialogTitle>
                        <DialogDescription>
                            {failedAction !== null
                                ? 'Fix or discard the failed action before ending the innings.'
                                : `${pendingCount} action(s) are still queued. Wait for sync to finish or go offline and retry.`}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            className="min-h-12 w-full"
                            onClick={() => setShowCompleteWarning(false)}
                        >
                            OK
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <div className="mx-auto flex min-h-full w-full max-w-lg flex-col pb-6">
                <div className="bg-background/95 sticky top-0 z-10 border-b px-4 py-2.5 backdrop-blur">
                    <div className="flex items-center justify-between gap-2">
                        <div className="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5">
                            <p className="text-3xl leading-none font-bold tracking-tight">
                                {state.total_runs}/{state.wickets}
                            </p>
                            <span className="text-lg leading-none font-semibold text-blue-600 dark:text-blue-400">
                                {oversDisplay}
                            </span>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            {state.is_last_over && !state.is_complete && (
                                <Badge className="border-amber-500/30 bg-amber-500/15 text-amber-700 dark:text-amber-300">
                                    LAST OVER
                                </Badge>
                            )}
                            <SyncIndicator
                                pendingCount={pendingCount}
                                isOnline={isOnline}
                                isFlushing={isFlushing}
                                failedAction={failedAction}
                                onReview={() => setShowErrorReview(true)}
                            />
                        </div>
                    </div>
                    <p className="text-muted-foreground mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs font-medium">
                        <CricketBatIcon />
                        <span>{battingSideName}</span>
                        <span className="text-muted-foreground/80">vs</span>
                        <span>{bowlingSideName}</span>
                        <CricketBallIcon />
                    </p>
                    {currentBowler && (
                        <p className="text-muted-foreground mt-0.5 text-xs">
                            Bowler: {displayPlayerName(currentBowler)}
                        </p>
                    )}
                    <div className="mt-2">
                        <OverStrip deliveries={currentOverDeliveries} />
                    </div>
                </div>

                {state.is_complete && (
                    <div className="mx-4 mt-4 space-y-3">
                        <div className="rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-3 text-center">
                            <p className="font-semibold text-green-700 dark:text-green-300">
                                Innings complete
                            </p>
                            <p className="text-sm">
                                Final score: {state.total_runs}/{state.wickets}
                            </p>
                            {canReopenInnings && (
                                <button
                                    type="button"
                                    disabled={submitting}
                                    onClick={reopenInnings}
                                    className="text-primary mt-2 text-sm underline underline-offset-4 disabled:opacity-50"
                                >
                                    Reopen innings
                                </button>
                            )}
                        </div>
                        {!canReopenInnings && (
                            <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-center">
                                <p className="font-semibold text-amber-800 dark:text-amber-200">
                                    Match locked — only an admin can reopen
                                </p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    You can view the scorecard and figures, but
                                    scoring is read-only.
                                </p>
                            </div>
                        )}
                    </div>
                )}

                <div className="flex flex-col gap-4 px-4 pt-4">
                    {showStrikerPickerUi && (
                        <div className="space-y-1.5">
                            {showEditBatsmenControl && (
                                <div className="flex justify-end">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="text-muted-foreground hover:text-foreground size-8"
                                        onClick={openBlockEdit}
                                        aria-label="Edit batsmen"
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                </div>
                            )}
                            <div
                                className={cn(
                                    'space-y-2 rounded-xl border p-3',
                                    strikerPickRequired
                                        ? 'border-primary/50 bg-primary/5'
                                        : 'border-transparent p-0',
                                )}
                            >
                                {strikerPickRequired && (
                                    <p className="text-center text-sm font-semibold">
                                        Select the striker for this ball
                                    </p>
                                )}
                                <div className="grid grid-cols-2 gap-2">
                                    {currentBlockPlayers.map((player) => {
                                        const isStriker =
                                            strikerId === player.id;

                                        return (
                                            <button
                                                key={player.id}
                                                type="button"
                                                disabled={inputsLocked}
                                                onClick={() =>
                                                    setStrikerId(player.id)
                                                }
                                                className={cn(
                                                    'min-h-12 rounded-xl border-2 px-3 py-2.5 text-left transition-colors',
                                                    isStriker
                                                        ? 'text-foreground border-green-600/50 bg-green-500/10 dark:border-green-500/40 dark:bg-green-500/15'
                                                        : 'border-input bg-background hover:bg-muted',
                                                    strikerPickRequired &&
                                                        !isStriker &&
                                                        'border-muted-foreground/20',
                                                    inputsLocked &&
                                                        'cursor-not-allowed opacity-50',
                                                )}
                                            >
                                                <span className="flex items-center gap-1.5 text-base font-semibold">
                                                    {isStriker && (
                                                        <CricketBatIcon className="size-3.5 shrink-0" />
                                                    )}
                                                    {displayPlayerName(player)}
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                    )}

                    {showBowlerPickerUi && (
                        <div className="space-y-2">
                            <Label htmlFor="bowler">Bowler this over</Label>
                            <Select
                                key={`bowler-${state.over_no}-${bowlerSelectResetKey}`}
                                value={bowlerSelectValue({
                                    bowlerMode,
                                    bowlerForCurrentOver,
                                })}
                                onValueChange={(value) => {
                                    if (value === EMPTY_SELECT_VALUE) {
                                        return;
                                    }

                                    if (value === GUEST_SELECT_VALUE) {
                                        setBowlerMode('guest');
                                        setBowlerId(null);
                                        setBowlerChosenOverNo(state.over_no);
                                        setBowlerGuestName('');

                                        return;
                                    }

                                    setBowlerMode('roster');
                                    setBowlerGuestName('');
                                    setBowlerId(Number(value));
                                    setBowlerChosenOverNo(state.over_no);
                                }}
                                disabled={
                                    inputsLocked ||
                                    state.balls_bowled_this_over > 0 ||
                                    resolvingGuestBowler
                                }
                            >
                                <SelectTrigger
                                    id="bowler"
                                    className="min-h-12 w-full"
                                >
                                    <SelectValue placeholder="Select bowler" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value={GUEST_SELECT_VALUE}
                                        className="italic"
                                    >
                                        Guest
                                    </SelectItem>
                                    {eligibleBowlers.map((player) => (
                                        <SelectItem
                                            key={player.id}
                                            value={String(player.id)}
                                        >
                                            {displayPlayerName(player)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {bowlerMode === 'guest' &&
                                state.balls_bowled_this_over === 0 && (
                                    <Input
                                        value={bowlerGuestName}
                                        onChange={(event) =>
                                            setBowlerGuestName(
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Name (optional — defaults to Guest)"
                                        className="min-h-11"
                                        disabled={
                                            inputsLocked || resolvingGuestBowler
                                        }
                                    />
                                )}
                        </div>
                    )}

                    {setupHint !== null &&
                        !scoringEnabled &&
                        !inputsLocked &&
                        !blockRequiredActive && (
                            <p className="text-muted-foreground text-center text-sm">
                                {setupHint}
                            </p>
                        )}

                    <div className="grid grid-cols-2 gap-3">
                        <Button
                            type="button"
                            variant={
                                activeExtra === 'wide' ? 'default' : 'outline'
                            }
                            disabled={!scoringEnabled}
                            className="min-h-12 text-base"
                            onClick={() => toggleExtra('wide')}
                        >
                            Wide
                        </Button>
                        <Button
                            type="button"
                            variant={
                                activeExtra === 'no_ball'
                                    ? 'default'
                                    : 'outline'
                            }
                            disabled={!scoringEnabled}
                            className="min-h-12 text-base"
                            onClick={() => toggleExtra('no_ball')}
                        >
                            No-ball
                        </Button>
                    </div>

                    <div className="grid grid-cols-4 gap-3">
                        {[0, 1, 2, 3, 4, 5, 6].map((runs) => (
                            <button
                                key={runs}
                                type="button"
                                disabled={!scoringEnabled}
                                onClick={() => recordRun(runs)}
                                className={cn(
                                    'bg-primary text-primary-foreground hover:bg-primary/90 min-h-16 rounded-xl text-2xl font-bold transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                                )}
                            >
                                {runs}
                            </button>
                        ))}
                    </div>

                    <div className="flex gap-3">
                        <Input
                            type="number"
                            min={-5}
                            max={20}
                            value={moreRuns}
                            disabled={!scoringEnabled}
                            onChange={(event) =>
                                setMoreRuns(event.target.value)
                            }
                            placeholder="7–20"
                            className="min-h-12 text-lg"
                        />
                        <Button
                            type="button"
                            disabled={!scoringEnabled || moreRuns === ''}
                            className="min-h-12 px-6"
                            onClick={recordMoreRuns}
                        >
                            Record
                        </Button>
                    </div>

                    <div className="space-y-3">
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={!scoringEnabled}
                            className="min-h-14 w-full text-lg"
                            onClick={() => setShowOutOptions((open) => !open)}
                        >
                            OUT
                        </Button>

                        {showOutOptions && (
                            <div className="grid grid-cols-5 gap-2">
                                {[-1, -2, -3, -4, -5].map((runs) => (
                                    <button
                                        key={runs}
                                        type="button"
                                        disabled={!scoringEnabled}
                                        onClick={() => recordOut(runs)}
                                        className="bg-destructive hover:bg-destructive/90 min-h-14 rounded-xl text-lg font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {runs}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    {state.balls_remaining === 0 && !state.is_complete && (
                        <div className="rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-4 text-center">
                            <p className="text-muted-foreground mb-3 text-sm">
                                Over limit reached — end the innings when ready.
                            </p>
                            <Button
                                type="button"
                                disabled={submitting}
                                className="min-h-14 w-full bg-green-600 text-lg hover:bg-green-600/90"
                                onClick={() => void endInnings()}
                            >
                                End innings
                            </Button>
                        </div>
                    )}

                    {!state.is_complete && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-14 w-full text-base"
                            onClick={undoLast}
                        >
                            Undo last ball
                        </Button>
                    )}

                    {!usingGuestBatters && (
                        <div>
                            <h2 className="mb-2 text-sm font-semibold">
                                Batting figures
                            </h2>
                            {battingFigures.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    No batters yet
                                </p>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="min-w-[5rem]">
                                                    Player
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    R
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    B
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    4
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    5
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    6
                                                </TableHead>
                                                <TableHead className="w-8 px-1 text-right">
                                                    W
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {battingFigures.map((figure) => (
                                                <TableRow key={figure.playerId}>
                                                    <TableCell className="px-2 py-2 text-xs font-medium">
                                                        {figure.player}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.runs}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.balls}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.fours}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.fives}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.sixes}
                                                    </TableCell>
                                                    <TableCell className="px-1 py-2 text-right text-xs">
                                                        {figure.dismissals}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </div>
                    )}

                    {!usingGuestBowlers && (
                        <div>
                            <h2 className="mb-2 text-sm font-semibold">
                                Bowling figures
                            </h2>
                            {bowlingFigures.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    No bowlers yet
                                </p>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Player</TableHead>
                                                <TableHead className="text-right">
                                                    O
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    R
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    W
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    ECON
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    WD
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    NB
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {bowlingFigures.map((figure) => (
                                                <TableRow key={figure.playerId}>
                                                    <TableCell className="font-medium">
                                                        {figure.name}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.overs}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.runs}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.wickets}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.economy.toFixed(
                                                            1,
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.wides}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {figure.no_balls}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

ScoringIndex.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: '/fixtures',
        },
        {
            title: 'Score',
            href: '/fixtures',
        },
    ],
};
