import {
    mergeDeliveryLog,
    type ServerDelivery,
} from '@/scoring/mergeDeliveryLog';
import { createSyncQueue } from '@/scoring/syncQueue';
import type {
    BattingBlockMap,
    Delivery,
    Player,
    Sender,
} from '@/scoring/types';
import type { BlockSlot, ServerBattingBlock } from './types';

export function emptyBlockSlot(): BlockSlot {
    return {
        mode: 'roster',
        playerId: null,
        guestName: '',
    };
}

export function getCsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

export function seedLog(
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

export function serverBlocksToMap(
    blocks: ServerBattingBlock[],
): BattingBlockMap {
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

export function seedBlocks(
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

export function playersForBlock(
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

export function createSender(inningsId: number): Sender {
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
