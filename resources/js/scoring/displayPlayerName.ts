import type { Player } from './types';

type NamedPlayer = Pick<Player, 'name' | 'is_guest' | 'deleted'>;

export function displayPlayerName(player: NamedPlayer): string {
    if (player.deleted) {
        return 'Player removed';
    }

    return player.is_guest ? 'Guest' : player.name;
}
