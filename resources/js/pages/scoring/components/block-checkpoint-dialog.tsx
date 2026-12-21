import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { displayPlayerName } from '@/scoring/displayPlayerName';
import type { Player } from '@/scoring/types';

export function BlockCheckpointDialog({
    open,
    currentBlockNumber,
    currentBlockPlayers,
    onContinue,
}: {
    open: boolean;
    currentBlockNumber: number;
    currentBlockPlayers: Player[];
    onContinue: () => void;
}) {
    return (
        <Dialog open={open}>
            <DialogContent
                className="[&>button.absolute]:hidden"
                onInteractOutside={(event) => event.preventDefault()}
                onEscapeKeyDown={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Next batting block</DialogTitle>
                    {currentBlockPlayers.length >= 2 && (
                        <DialogDescription className="text-base">
                            Block {currentBlockNumber} —{' '}
                            {currentBlockPlayers
                                .map((player) => displayPlayerName(player))
                                .join(' & ')}
                        </DialogDescription>
                    )}
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-2">
                    <Button
                        type="button"
                        className="min-h-12 w-full"
                        onClick={onContinue}
                    >
                        Continue
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
