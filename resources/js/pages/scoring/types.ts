import type { ServerDelivery } from '@/scoring/mergeDeliveryLog';
import type { Player, SyncAction, Delivery } from '@/scoring/types';

export type ScoringState = {
    over_no: number;
    balls_bowled_this_over: number;
    balls_per_over: number;
    is_last_over: boolean;
    total_runs: number;
    wickets: number;
    is_complete: boolean;
    balls_remaining: number;
    current_block_number: number | null;
};

export type ServerBattingBlock = {
    block_number: number;
    player_a_id: number | null;
    player_b_id: number | null;
};

export type ScoringPageProps = {
    innings: {
        id: number;
        batting_team_id: number | null;
        sequence: number;
    };
    fixture: {
        id: number;
        match_label: string;
        overs: number;
        balls_per_over: number;
    };
    battingSideName: string;
    bowlingSideName: string;
    battingPlayers: Player[];
    bowlingPlayers: Player[];
    usingGuestBatters: boolean;
    usingGuestBowlers: boolean;
    players: Player[];
    state: ScoringState;
    deliveries?: ServerDelivery[];
    lastStrikerId: number | null;
    currentOverBowlerId: number | null;
    previousOverBowlerId: number | null;
    battingBlocks: ServerBattingBlock[];
};

export type FailedAction = {
    action: SyncAction;
    message?: string;
    undoneDelivery?: Delivery;
};

export type BlockSlot = {
    mode: 'roster' | 'guest';
    playerId: number | null;
    guestName: string;
};
