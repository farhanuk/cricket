import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { FailedAction } from '../types';

export function SyncErrorDialog({
    open,
    failedAction,
    failedActionSummary,
    onOpenChange,
    onDiscard,
    onRetry,
}: {
    open: boolean;
    failedAction: FailedAction | null;
    failedActionSummary: string;
    onOpenChange: (open: boolean) => void;
    onDiscard: () => void;
    onRetry: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Sync error</DialogTitle>
                    <DialogDescription>
                        {failedAction?.message ??
                            'The server rejected this action.'}
                    </DialogDescription>
                </DialogHeader>
                <p className="text-sm font-medium">{failedActionSummary}</p>
                <DialogFooter className="gap-2 sm:gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-12 flex-1"
                        onClick={onDiscard}
                    >
                        Discard local change
                    </Button>
                    {(failedAction?.action.type === 'record' ||
                        failedAction?.action.type === 'store_block') && (
                        <Button
                            type="button"
                            className="min-h-12 flex-1"
                            onClick={onRetry}
                        >
                            Retry save
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
