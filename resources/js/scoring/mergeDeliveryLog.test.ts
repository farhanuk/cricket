import { describe, expect, it } from 'vitest';
import { deriveState } from './deriveState';
import {
    mergeDeliveryLog,
    serverDeliveryToClient,
    type ServerDelivery,
} from './mergeDeliveryLog';
import type { Delivery, FixtureConfig, SyncAction } from './types';

const fixture: FixtureConfig = { overs: 12, balls_per_over: 6 };

const SERVER_UUID_A = '550e8400-e29b-41d4-a716-446655440001';
const SERVER_UUID_B = '550e8400-e29b-41d4-a716-446655440002';
const PENDING_UUID = '550e8400-e29b-41d4-a716-446655440099';

function serverDelivery(
    overrides: Partial<ServerDelivery> & { runs: number },
    index = 0,
): ServerDelivery {
    return {
        id: index + 1,
        client_uuid: null,
        striker_id: null,
        bowler_id: null,
        is_out: false,
        extra_type: null,
        ...overrides,
    };
}

describe('mergeDeliveryLog', () => {
    it('hydrates deriveState from server deliveries when local storage is empty', () => {
        const server: ServerDelivery[] = [
            {
                id: 1,
                client_uuid: SERVER_UUID_A,
                striker_id: 1,
                bowler_id: 2,
                runs: 4,
                is_out: false,
                extra_type: null,
            },
            {
                id: 2,
                client_uuid: SERVER_UUID_B,
                striker_id: 1,
                bowler_id: 2,
                runs: 6,
                is_out: false,
                extra_type: null,
            },
        ];

        const log = mergeDeliveryLog(server, [], []);
        const state = deriveState(log, fixture, 'ours');

        expect(log).toHaveLength(2);
        expect(state.total_runs).toBe(10);
        expect(state.balls_bowled_this_over).toBe(2);
    });

    it('appends a pending local record without double-counting an existing server uuid', () => {
        const server: ServerDelivery[] = [
            {
                id: 1,
                client_uuid: SERVER_UUID_A,
                striker_id: null,
                bowler_id: null,
                runs: 4,
                is_out: false,
                extra_type: null,
            },
        ];

        const duplicateLocal: Delivery = {
            client_uuid: SERVER_UUID_A,
            striker_id: null,
            bowler_id: null,
            runs: 99,
            is_out: false,
            extra_type: null,
        };

        const pending: SyncAction[] = [
            {
                type: 'record',
                client_uuid: SERVER_UUID_A,
                payload: {
                    runs: 99,
                    is_out: false,
                },
            },
            {
                type: 'record',
                client_uuid: PENDING_UUID,
                payload: {
                    runs: 2,
                    is_out: false,
                },
            },
        ];

        const log = mergeDeliveryLog(server, [duplicateLocal], pending);

        expect(log).toHaveLength(2);
        expect(log[0].client_uuid).toBe(SERVER_UUID_A);
        expect(log[0].runs).toBe(4);
        expect(log[1].client_uuid).toBe(PENDING_UUID);
        expect(log[1].runs).toBe(2);

        const state = deriveState(log, fixture, 'ours');
        expect(state.total_runs).toBe(6);
    });

    it('assigns stable client uuids for legacy server rows without client_uuid', () => {
        const server = [serverDelivery({ id: 5, runs: 1 }, 0)];
        const first = serverDeliveryToClient(server[0], 0);
        const second = serverDeliveryToClient(server[0], 0);

        expect(first.client_uuid).toBe('server-5-0');
        expect(second.client_uuid).toBe(first.client_uuid);
    });
});
