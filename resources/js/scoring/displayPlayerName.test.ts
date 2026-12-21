import { describe, expect, it } from 'vitest';
import { displayPlayerName } from './displayPlayerName';

describe('displayPlayerName', () => {
    it('returns Guest for guest players regardless of stored name', () => {
        expect(displayPlayerName({ name: 'Player 1', is_guest: true })).toBe(
            'Guest',
        );
    });

    it('returns the real name for roster players', () => {
        expect(displayPlayerName({ name: 'Alex', is_guest: false })).toBe(
            'Alex',
        );
    });

    it('returns Player removed for soft-deleted players', () => {
        expect(
            displayPlayerName({
                name: 'Alex',
                is_guest: false,
                deleted: true,
            }),
        ).toBe('Player removed');
    });
});
