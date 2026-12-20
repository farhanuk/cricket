export const GUEST_SELECT_VALUE = '__guest__';
export const EMPTY_SELECT_VALUE = '__empty__';

export function resolveBowlerForCurrentOver(input: {
    bowlerFromLog: number | null;
    chosenBowlerId: number | null;
    chosenForOverNo: number | null;
    overNo: number;
}): number | null {
    if (input.bowlerFromLog !== null) {
        return input.bowlerFromLog;
    }

    if (
        input.chosenBowlerId !== null &&
        input.chosenForOverNo === input.overNo
    ) {
        return input.chosenBowlerId;
    }

    return null;
}

export function bowlerSelectValue(input: {
    bowlerMode: 'roster' | 'guest';
    bowlerForCurrentOver: number | null;
}): string {
    if (input.bowlerMode === 'guest') {
        return GUEST_SELECT_VALUE;
    }

    if (input.bowlerForCurrentOver !== null) {
        return String(input.bowlerForCurrentOver);
    }

    return EMPTY_SELECT_VALUE;
}

export function isStrikerReady(
    strikerId: number | null,
    blockPlayerIds: number[],
): boolean {
    return strikerId !== null && blockPlayerIds.includes(strikerId);
}

/** Guards the optimistic record path before a bowler guest slot is resolved. */
export function canRecordDelivery(input: {
    inputsLocked: boolean;
    failedAction: boolean;
    blockRequiredActive: boolean;
    strikerId: number | null;
    blockPlayerIds: number[];
    usingGuestBowlers: boolean;
    bowlerMode: 'roster' | 'guest';
    bowlerForCurrentOver: number | null;
}): boolean {
    if (input.inputsLocked || input.failedAction || input.blockRequiredActive) {
        return false;
    }

    if (!isStrikerReady(input.strikerId, input.blockPlayerIds)) {
        return false;
    }

    if (input.usingGuestBowlers) {
        return input.bowlerForCurrentOver !== null;
    }

    if (input.bowlerMode === 'roster' && input.bowlerForCurrentOver === null) {
        return false;
    }

    return true;
}

export function isBowlerReady(input: {
    usingGuestBowlers: boolean;
    bowlerForCurrentOver: number | null;
    bowlerMode: 'roster' | 'guest';
}): boolean {
    if (input.usingGuestBowlers) {
        return input.bowlerForCurrentOver !== null;
    }

    return input.bowlerForCurrentOver !== null || input.bowlerMode === 'guest';
}

export function isScoringEnabled(input: {
    inputsLocked: boolean;
    failedAction: boolean;
    blockRequiredActive: boolean;
    resolvingGuestBowler: boolean;
    strikerReady: boolean;
    bowlerReady: boolean;
}): boolean {
    return (
        !input.inputsLocked &&
        !input.failedAction &&
        !input.blockRequiredActive &&
        !input.resolvingGuestBowler &&
        input.strikerReady &&
        input.bowlerReady
    );
}

export function guestBowlerSlotForOver(
    overNo: number,
    rosterLength: number,
): number {
    if (rosterLength <= 0) {
        return 0;
    }

    return (overNo - 1) % rosterLength;
}

export function shouldClearBowlerAfterUndo(input: {
    ballsBowledThisOver: number;
    bowlerFromLog: number | null;
}): boolean {
    return input.ballsBowledThisOver === 0 && input.bowlerFromLog === null;
}

/** Batting side: roster innings need a confirmed pair before striker UI. */
export function battingBlockReady(input: {
    usingGuestBatters: boolean;
    blockPlayerCount: number;
}): boolean {
    return input.usingGuestBatters || input.blockPlayerCount >= 2;
}

export function showStrikerPicker(input: {
    usingGuestBatters: boolean;
    blockRequiredActive: boolean;
    blockPlayerCount: number;
}): boolean {
    return (
        !input.usingGuestBatters &&
        !input.blockRequiredActive &&
        input.blockPlayerCount >= 2
    );
}

export function showBowlerPicker(input: {
    usingGuestBowlers: boolean;
}): boolean {
    return !input.usingGuestBowlers;
}

export function scoringSetupHint(input: {
    showStrikerPicker: boolean;
    showBowlerPicker: boolean;
    strikerReady: boolean;
    bowlerReady: boolean;
}): string | null {
    if (!input.showStrikerPicker && !input.showBowlerPicker) {
        return null;
    }

    if (
        input.showStrikerPicker &&
        input.showBowlerPicker &&
        !input.strikerReady &&
        !input.bowlerReady
    ) {
        return 'Select a striker and bowler';
    }

    if (input.showStrikerPicker && !input.strikerReady) {
        return 'Select the striker for this ball';
    }

    if (input.showBowlerPicker && !input.bowlerReady) {
        return 'Select a bowler for this over';
    }

    return null;
}
