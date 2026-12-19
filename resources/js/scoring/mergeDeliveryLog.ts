import type { Delivery, ExtraType, RecordPayload, SyncAction } from './types';

export type ServerDelivery = {
    id?: number;
    client_uuid: string | null;
    striker_id: number | null;
    bowler_id: number | null;
    runs: number;
    is_out: boolean;
    extra_type: ExtraType | null;
};

export function serverDeliveryToClient(
    delivery: ServerDelivery,
    index: number,
): Delivery {
    return {
        client_uuid:
            delivery.client_uuid ?? `server-${delivery.id ?? index}-${index}`,
        striker_id: delivery.striker_id,
        bowler_id: delivery.bowler_id,
        runs: delivery.runs,
        is_out: delivery.is_out,
        extra_type: delivery.extra_type,
    };
}

function recordPayloadToDelivery(
    payload: RecordPayload,
    clientUuid: string,
): Delivery {
    return {
        client_uuid: clientUuid,
        striker_id: payload.striker_id ?? null,
        bowler_id: payload.bowler_id ?? null,
        runs: payload.runs,
        is_out: payload.is_out ?? false,
        extra_type: payload.extra_type ?? null,
    };
}

/**
 * Hydrate the client delivery log from server deliveries, then append any
 * local-only balls (pending sync or optimistic) deduped by client_uuid.
 */
export function mergeDeliveryLog(
    serverDeliveries: ServerDelivery[] | undefined,
    localLog: Delivery[],
    pending: SyncAction[],
): Delivery[] {
    const merged = (serverDeliveries ?? []).map(serverDeliveryToClient);
    const seen = new Set(merged.map((delivery) => delivery.client_uuid));

    for (const delivery of localLog) {
        if (seen.has(delivery.client_uuid)) {
            continue;
        }

        merged.push(delivery);
        seen.add(delivery.client_uuid);
    }

    for (const action of pending) {
        if (action.type !== 'record' || action.payload === undefined) {
            continue;
        }

        if (seen.has(action.client_uuid)) {
            continue;
        }

        merged.push(
            recordPayloadToDelivery(action.payload, action.client_uuid),
        );
        seen.add(action.client_uuid);
    }

    return merged;
}
