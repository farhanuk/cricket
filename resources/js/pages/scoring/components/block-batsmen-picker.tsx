import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
} from '@/scoring/scorerSelection';
import type { Player } from '@/scoring/types';
import type { BlockSlot } from '../types';

export function BlockBatsmenPicker({
    open,
    blockRequiredActive,
    currentBlockNumber,
    blockSlots,
    availableRosterForBlock,
    sameRosterTwice,
    canPickBlockPair,
    onOpenChange,
    onUpdateSlot,
    onCancel,
    onConfirm,
}: {
    open: boolean;
    blockRequiredActive: boolean;
    currentBlockNumber: number;
    blockSlots: [BlockSlot, BlockSlot];
    availableRosterForBlock: Player[];
    sameRosterTwice: boolean;
    canPickBlockPair: boolean;
    onOpenChange: (open: boolean) => void;
    onUpdateSlot: (index: 0 | 1, next: Partial<BlockSlot>) => void;
    onCancel: () => void;
    onConfirm: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className={
                    blockRequiredActive
                        ? '[&>button.absolute]:hidden'
                        : undefined
                }
                onInteractOutside={(event) => {
                    if (blockRequiredActive) {
                        event.preventDefault();
                    }
                }}
                onEscapeKeyDown={(event) => {
                    if (blockRequiredActive) {
                        event.preventDefault();
                    }
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        Choose batsmen for block {currentBlockNumber}
                    </DialogTitle>
                    <DialogDescription>
                        Each slot can be a squad player or a guest. Squad
                        players bat in one block only.
                    </DialogDescription>
                </DialogHeader>
                <div className="-mx-1 max-h-[min(50dvh,22rem)] space-y-4 overflow-y-auto px-1">
                    {([0, 1] as const).map((slotIndex) => {
                        const slot = blockSlots[slotIndex];
                        const otherSlot = blockSlots[slotIndex === 0 ? 1 : 0];
                        const selectValue =
                            slot.mode === 'guest'
                                ? GUEST_SELECT_VALUE
                                : slot.playerId !== null
                                  ? String(slot.playerId)
                                  : EMPTY_SELECT_VALUE;
                        const options = availableRosterForBlock.filter(
                            (player) =>
                                !(
                                    otherSlot.mode === 'roster' &&
                                    otherSlot.playerId === player.id
                                ),
                        );

                        return (
                            <div key={slotIndex} className="space-y-2">
                                <Label htmlFor={`block-slot-${slotIndex}`}>
                                    Batsman {slotIndex === 0 ? 'A' : 'B'}
                                </Label>
                                <Select
                                    value={selectValue}
                                    onValueChange={(value) => {
                                        if (value === GUEST_SELECT_VALUE) {
                                            onUpdateSlot(slotIndex, {
                                                mode: 'guest',
                                                playerId: null,
                                            });

                                            return;
                                        }

                                        onUpdateSlot(slotIndex, {
                                            mode: 'roster',
                                            playerId: Number(value),
                                            guestName: '',
                                        });
                                    }}
                                >
                                    <SelectTrigger
                                        id={`block-slot-${slotIndex}`}
                                        className="min-h-12 w-full"
                                    >
                                        <SelectValue placeholder="Select batsman" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            value={GUEST_SELECT_VALUE}
                                            className="italic"
                                        >
                                            Guest
                                        </SelectItem>
                                        {options.map((player) => (
                                            <SelectItem
                                                key={player.id}
                                                value={String(player.id)}
                                            >
                                                {displayPlayerName(player)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {slot.mode === 'guest' && (
                                    <Input
                                        value={slot.guestName}
                                        onChange={(event) =>
                                            onUpdateSlot(slotIndex, {
                                                guestName: event.target.value,
                                            })
                                        }
                                        placeholder="Name (optional — defaults to Guest)"
                                        className="min-h-11"
                                    />
                                )}
                            </div>
                        );
                    })}
                    {sameRosterTwice && (
                        <p className="text-destructive text-sm">
                            Choose two different batsmen for this block.
                        </p>
                    )}
                    {availableRosterForBlock.length === 0 &&
                        blockSlots.every((slot) => slot.mode !== 'guest') && (
                            <p className="text-muted-foreground text-sm">
                                No squad players left — pick Guest for one or
                                both slots.
                            </p>
                        )}
                </div>
                <DialogFooter className="gap-2 sm:gap-2">
                    {!blockRequiredActive && (
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-12 flex-1"
                            onClick={onCancel}
                        >
                            Cancel
                        </Button>
                    )}
                    <Button
                        type="button"
                        className="min-h-12 flex-1"
                        disabled={!canPickBlockPair}
                        onClick={onConfirm}
                    >
                        {blockRequiredActive ? 'Start block' : 'Save batsmen'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
