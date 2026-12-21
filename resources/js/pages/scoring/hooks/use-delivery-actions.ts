import { useState } from 'react';
import { currentOverBowlerId } from '@/scoring/clientFigures';
import { generateClientUuid } from '@/scoring/deliveryLog';
import { deriveState } from '@/scoring/deriveState';
import {
    canRecordDelivery,
    shouldClearBowlerAfterUndo,
} from '@/scoring/scorerSelection';
import type { createSyncQueue } from '@/scoring/syncQueue';
import type { Delivery, ExtraType, RecordPayload } from '@/scoring/types';
import type { FailedAction } from '../types';

export function useDeliveryActions({
    fixtureConfig,
    sync,
    lastUndoneDeliveryRef,
    refreshFromSync,
    runFlush,
    inputsLocked,
    failedAction,
    blockRequiredActive,
    strikerId,
    setStrikerId,
    blockPlayerIds,
    usingGuestBowlers,
    bowlerMode,
    bowlerForCurrentOver,
    ensureGuestBowler,
    clearBowlerSelection,
}: {
    fixtureConfig: { overs: number; balls_per_over: number };
    sync: ReturnType<typeof createSyncQueue>;
    lastUndoneDeliveryRef: { current: Delivery | undefined };
    refreshFromSync: () => void;
    runFlush: () => Promise<void>;
    inputsLocked: boolean;
    failedAction: FailedAction | null;
    blockRequiredActive: boolean;
    strikerId: number | null;
    setStrikerId: (value: number | null) => void;
    blockPlayerIds: number[];
    usingGuestBowlers: boolean;
    bowlerMode: 'roster' | 'guest';
    bowlerForCurrentOver: number | null;
    ensureGuestBowler: () => Promise<number | null>;
    clearBowlerSelection: () => void;
}) {
    const [activeExtra, setActiveExtra] = useState<ExtraType | null>(null);
    const [showOutOptions, setShowOutOptions] = useState(false);
    const [moreRuns, setMoreRuns] = useState('');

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
            clearBowlerSelection();
        }

        void runFlush();
    };

    const toggleExtra = (extra: ExtraType) => {
        setActiveExtra((current) => (current === extra ? null : extra));
    };

    return {
        activeExtra,
        showOutOptions,
        setShowOutOptions,
        moreRuns,
        setMoreRuns,
        recordRun,
        recordOut,
        recordMoreRuns,
        undoLast,
        toggleExtra,
    };
}
