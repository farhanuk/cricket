import { useEffect, useMemo, useState } from 'react';
import {
    battingFiguresFromLog,
    bowlingFiguresFromLog,
} from '@/scoring/clientFigures';
import { generateClientUuid } from '@/scoring/deliveryLog';
import {
    battingBlockReady,
    guestBowlerSlotForOver,
    isBowlerReady,
    isScoringEnabled,
    isStrikerReady,
    resolveBowlerForCurrentOver,
    scoringSetupHint,
    showBowlerPicker,
    showStrikerPicker,
} from '@/scoring/scorerSelection';
import type { BattingBlockMap, Delivery, Player } from '@/scoring/types';
import type { createSyncQueue } from '@/scoring/syncQueue';
import { BLOCK_CHECKPOINT_OVERS } from '../constants';
import { emptyBlockSlot, getCsrfToken, playersForBlock } from '../syncHelpers';
import type {
    BlockSlot,
    FailedAction,
    ScoringPageProps,
    ScoringState,
} from '../types';

export function useScoringRoster({
    props,
    deliveries,
    blockMap,
    extraBatters,
    state,
    currentOverBowlerIdValue,
    previousOverBowlerIdValue,
    fixtureConfig,
    sync,
    failedAction,
    refreshFromSync,
    runFlush,
}: {
    props: ScoringPageProps;
    deliveries: Delivery[];
    blockMap: BattingBlockMap;
    extraBatters: Player[];
    state: ScoringState;
    currentOverBowlerIdValue: number | null;
    previousOverBowlerIdValue: number | null;
    fixtureConfig: { overs: number; balls_per_over: number };
    sync: ReturnType<typeof createSyncQueue>;
    failedAction: FailedAction | null;
    refreshFromSync: () => void;
    runFlush: () => Promise<void>;
}) {
    const {
        innings,
        battingPlayers,
        bowlingPlayers,
        usingGuestBatters,
        usingGuestBowlers,
    } = props;

    const [extraBowlers, setExtraBowlers] = useState<Player[]>([]);
    const [bowlerMode, setBowlerMode] = useState<'roster' | 'guest'>('roster');
    const [bowlerGuestName, setBowlerGuestName] = useState('');
    const [resolvingGuestBowler, setResolvingGuestBowler] = useState(false);
    const [blockSlots, setBlockSlots] = useState<[BlockSlot, BlockSlot]>([
        emptyBlockSlot(),
        emptyBlockSlot(),
    ]);
    const [blockEditOpen, setBlockEditOpen] = useState(false);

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

    const battingFigures = battingFiguresFromLog(
        deliveries,
        fixtureConfig,
        knownBatters,
        blockMap,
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

    const selectGuestBowler = () => {
        setBowlerMode('guest');
        setBowlerId(null);
        setBowlerChosenOverNo(state.over_no);
        setBowlerGuestName('');
    };

    const selectRosterBowler = (playerId: number) => {
        setBowlerMode('roster');
        setBowlerGuestName('');
        setBowlerId(playerId);
        setBowlerChosenOverNo(state.over_no);
    };

    const closeBlockSelection = () => {
        setBlockEditOpen(false);
        setBlockSlots([emptyBlockSlot(), emptyBlockSlot()]);
    };

    const clearBowlerSelection = () => {
        setBowlerId(null);
        setBowlerChosenOverNo(null);
        setBowlerMode('roster');
        setBowlerGuestName('');
        setBowlerSelectResetKey((current) => current + 1);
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

    return {
        extraBowlers,
        knownBatters,
        currentBlockNumber,
        currentBlockPlayers,
        battingFigures,
        bowlingFigures,
        strikerId,
        setStrikerId,
        bowlerId,
        bowlerMode,
        bowlerGuestName,
        setBowlerGuestName,
        resolvingGuestBowler,
        blockSlots,
        blockSelectionOpen,
        blockRequiredActive,
        blockCheckpointActive,
        showEditBatsmenControl,
        availableRosterForBlock,
        sameRosterTwice,
        canPickBlockPair,
        acknowledgeBlockCheckpoint,
        updateBlockSlot,
        confirmBlockSelection,
        openBlockEdit,
        closeBlockSelection,
        blockPlayerIds,
        bowlerForCurrentOver,
        inputsLocked,
        scoringEnabled,
        showStrikerPickerUi,
        showBowlerPickerUi,
        strikerPickRequired,
        setupHint,
        currentBowler,
        eligibleBowlers,
        ensureGuestBowler,
        selectGuestBowler,
        selectRosterBowler,
        clearBowlerSelection,
        bowlerSelectResetKey,
        ballsBowledThisOver: state.balls_bowled_this_over,
        overNo: state.over_no,
        usingGuestBatters,
        usingGuestBowlers,
    };
}
