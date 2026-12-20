import type { Player } from './types';

type NamedPlayer = Pick<Player, 'name' | 'is_guest'>;

export function displayPlayerName(player: NamedPlayer): string {
    return player.is_guest ? 'Guest' : player.name;
}
