import { describe, expect, it } from 'vitest';
import {
    EMPTY_SELECT_VALUE,
    GUEST_SELECT_VALUE,
    bowlerSelectValue,
    guestBowlerSlotForOver,
    isScoringEnabled,
    resolveBowlerForCurrentOver,
    battingBlockReady,
    canRecordDelivery,
    scoringSetupHint,
    shouldClearBowlerAfterUndo,
    showBowlerPicker,
    showStrikerPicker,
} from './scorerSelection';

describe('resolveBowlerForCurrentOver', () => {
    it('uses the log bowler when the over has deliveries', () => {
        expect(
            resolveBowlerForCurrentOver({
                bowlerFromLog: 42,
                chosenBowlerId: 99,
                chosenForOverNo: 1,
                overNo: 1,
            }),
        ).toBe(42);
    });

    it('uses a manual choice on an empty over after undo', () => {
        expect(
            resolveBowlerForCurrentOver({
                bowlerFromLog: null,
                chosenBowlerId: 7,
                chosenForOverNo: 2,
                overNo: 2,
            }),
        ).toBe(7);
    });

    it('ignores a stale bowler choice from a previous over', () => {
        expect(
            resolveBowlerForCurrentOver({
                bowlerFromLog: null,
                chosenBowlerId: 7,
                chosenForOverNo: 1,
                overNo: 2,
            }),
        ).toBeNull();
    });
});

describe('bowlerSelectValue', () => {
    it('is always defined for controlled Selects', () => {
        expect(
            bowlerSelectValue({
                bowlerMode: 'roster',
                bowlerForCurrentOver: null,
            }),
        ).toBe(EMPTY_SELECT_VALUE);

        expect(
            bowlerSelectValue({
                bowlerMode: 'roster',
                bowlerForCurrentOver: 3,
            }),
        ).toBe('3');

        expect(
            bowlerSelectValue({
                bowlerMode: 'guest',
                bowlerForCurrentOver: null,
            }),
        ).toBe(GUEST_SELECT_VALUE);
    });
});

describe('canRecordDelivery', () => {
    it('allows recording when striker and roster bowler are ready', () => {
        expect(
            canRecordDelivery({
                inputsLocked: false,
                failedAction: false,
                blockRequiredActive: false,
                strikerId: 10,
                blockPlayerIds: [10, 11],
                usingGuestBowlers: false,
                bowlerMode: 'roster',
                bowlerForCurrentOver: 20,
            }),
        ).toBe(true);
    });

    it('blocks recording without a selected striker', () => {
        expect(
            canRecordDelivery({
                inputsLocked: false,
                failedAction: false,
                blockRequiredActive: false,
                strikerId: null,
                blockPlayerIds: [10, 11],
                usingGuestBowlers: false,
                bowlerMode: 'roster',
                bowlerForCurrentOver: 20,
            }),
        ).toBe(false);
    });
});

describe('isScoringEnabled', () => {
    it('re-enables after undo when striker and bowler are ready again', () => {
        const base = {
            inputsLocked: false,
            failedAction: false,
            blockRequiredActive: false,
            resolvingGuestBowler: false,
            strikerReady: true,
            bowlerReady: true,
        };

        expect(isScoringEnabled(base)).toBe(true);

        expect(
            isScoringEnabled({
                ...base,
                strikerReady: false,
            }),
        ).toBe(false);

        expect(
            isScoringEnabled({
                ...base,
                bowlerReady: false,
            }),
        ).toBe(false);
    });
});

describe('shouldClearBowlerAfterUndo', () => {
    it('clears bowler UI when undo empties the over', () => {
        expect(
            shouldClearBowlerAfterUndo({
                ballsBowledThisOver: 0,
                bowlerFromLog: null,
            }),
        ).toBe(true);

        expect(
            shouldClearBowlerAfterUndo({
                ballsBowledThisOver: 1,
                bowlerFromLog: 5,
            }),
        ).toBe(false);
    });
});

describe('picker visibility', () => {
    it('shows striker picker for roster batting regardless of guest bowling', () => {
        expect(
            showStrikerPicker({
                usingGuestBatters: false,
                blockRequiredActive: false,
                blockPlayerCount: 2,
            }),
        ).toBe(true);

        expect(showBowlerPicker({ usingGuestBowlers: true })).toBe(false);
    });

    it('hides striker picker for guest batting and bowler picker for guest bowling', () => {
        expect(
            showStrikerPicker({
                usingGuestBatters: true,
                blockRequiredActive: false,
                blockPlayerCount: 2,
            }),
        ).toBe(false);

        expect(showBowlerPicker({ usingGuestBowlers: false })).toBe(true);
    });

    it('treats roster innings without a pair as block-required', () => {
        expect(
            battingBlockReady({
                usingGuestBatters: false,
                blockPlayerCount: 0,
            }),
        ).toBe(false);
    });
});

describe('scoringSetupHint', () => {
    it('omits striker hint when the striker picker is hidden', () => {
        expect(
            scoringSetupHint({
                showStrikerPicker: false,
                showBowlerPicker: true,
                strikerReady: false,
                bowlerReady: false,
            }),
        ).toBe('Select a bowler for this over');
    });
});

describe('guestBowlerSlotForOver', () => {
    it('rotates guest bowler slots per over', () => {
        expect(guestBowlerSlotForOver(1, 8)).toBe(0);
        expect(guestBowlerSlotForOver(2, 8)).toBe(1);
        expect(guestBowlerSlotForOver(9, 8)).toBe(0);
    });
});
