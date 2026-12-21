import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { displayPlayerName } from '@/scoring/displayPlayerName';
import {
    EMPTY_SELECT_VALUE,
    GUEST_SELECT_VALUE,
    bowlerSelectValue,
} from '@/scoring/scorerSelection';
import type { Player } from '@/scoring/types';

export function BowlerPicker({
    overNo,
    ballsBowledThisOver,
    bowlerSelectResetKey,
    bowlerMode,
    bowlerForCurrentOver,
    eligibleBowlers,
    bowlerGuestName,
    inputsLocked,
    resolvingGuestBowler,
    onSelectGuest,
    onSelectRoster,
    onGuestNameChange,
}: {
    overNo: number;
    ballsBowledThisOver: number;
    bowlerSelectResetKey: number;
    bowlerMode: 'roster' | 'guest';
    bowlerForCurrentOver: number | null;
    eligibleBowlers: Player[];
    bowlerGuestName: string;
    inputsLocked: boolean;
    resolvingGuestBowler: boolean;
    onSelectGuest: () => void;
    onSelectRoster: (playerId: number) => void;
    onGuestNameChange: (name: string) => void;
}) {
    return (
        <div className="space-y-2">
            <Label htmlFor="bowler">Bowler this over</Label>
            <Select
                key={`bowler-${overNo}-${bowlerSelectResetKey}`}
                value={bowlerSelectValue({
                    bowlerMode,
                    bowlerForCurrentOver,
                })}
                onValueChange={(value) => {
                    if (value === EMPTY_SELECT_VALUE) {
                        return;
                    }

                    if (value === GUEST_SELECT_VALUE) {
                        onSelectGuest();

                        return;
                    }

                    onSelectRoster(Number(value));
                }}
                disabled={
                    inputsLocked ||
                    ballsBowledThisOver > 0 ||
                    resolvingGuestBowler
                }
            >
                <SelectTrigger id="bowler" className="min-h-12 w-full">
                    <SelectValue placeholder="Select bowler" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={GUEST_SELECT_VALUE} className="italic">
                        Guest
                    </SelectItem>
                    {eligibleBowlers.map((player) => (
                        <SelectItem key={player.id} value={String(player.id)}>
                            {displayPlayerName(player)}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {bowlerMode === 'guest' && ballsBowledThisOver === 0 && (
                <Input
                    value={bowlerGuestName}
                    onChange={(event) => onGuestNameChange(event.target.value)}
                    placeholder="Name (optional — defaults to Guest)"
                    className="min-h-11"
                    disabled={inputsLocked || resolvingGuestBowler}
                />
            )}
        </div>
    );
}
