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

export function CompleteWarningDialog({
    open,
    failedAction,
    pendingCount,
    onOpenChange,
    onDismiss,
}: {
    open: boolean;
    failedAction: FailedAction | null;
    pendingCount: number;
    onOpenChange: (open: boolean) => void;
    onDismiss: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Still syncing</DialogTitle>
                    <DialogDescription>
                        {failedAction !== null
                            ? 'Fix or discard the failed action before ending the innings.'
                            : `${pendingCount} action(s) are still queued. Wait for sync to finish or go offline and retry.`}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        className="min-h-12 w-full"
                        onClick={onDismiss}
                    >
                        OK
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
