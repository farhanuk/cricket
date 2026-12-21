import { Badge } from '@/components/ui/badge';
import type { OverStripDelivery } from '@/scoring/clientFigures';
import { displayPlayerName } from '@/scoring/displayPlayerName';
import type { Player } from '@/scoring/types';
import type { FailedAction, ScoringState } from '../types';
import { CricketBallIcon, CricketBatIcon } from './cricket-icons';
import { OverStrip } from './over-strip';
import { SyncIndicator } from './sync-indicator';

export function ScoreHeader({
    state,
    oversDisplay,
    battingSideName,
    bowlingSideName,
    currentBowler,
    currentOverDeliveries,
    pendingCount,
    isOnline,
    isFlushing,
    failedAction,
    onReviewSyncError,
}: {
    state: ScoringState;
    oversDisplay: string;
    battingSideName: string;
    bowlingSideName: string;
    currentBowler: Player | undefined;
    currentOverDeliveries: OverStripDelivery[];
    pendingCount: number;
    isOnline: boolean;
    isFlushing: boolean;
    failedAction: FailedAction | null;
    onReviewSyncError: () => void;
}) {
    return (
        <div className="bg-background/95 sticky top-0 z-10 border-b px-4 py-2.5 backdrop-blur">
            <div className="flex items-center justify-between gap-2">
                <div className="flex min-w-0 flex-wrap items-baseline gap-x-2 gap-y-0.5">
                    <p className="text-3xl leading-none font-bold tracking-tight">
                        {state.total_runs}/{state.wickets}
                    </p>
                    <span className="text-lg leading-none font-semibold text-blue-600 dark:text-blue-400">
                        {oversDisplay}
                    </span>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    {state.is_last_over && !state.is_complete && (
                        <Badge className="border-amber-500/30 bg-amber-500/15 text-amber-700 dark:text-amber-300">
                            LAST OVER
                        </Badge>
                    )}
                    <SyncIndicator
                        pendingCount={pendingCount}
                        isOnline={isOnline}
                        isFlushing={isFlushing}
                        failedAction={failedAction}
                        onReview={onReviewSyncError}
                    />
                </div>
            </div>
            <p className="text-muted-foreground mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs font-medium">
                <CricketBatIcon />
                <span>{battingSideName}</span>
                <span className="text-muted-foreground/80">vs</span>
                <span>{bowlingSideName}</span>
                <CricketBallIcon />
            </p>
            {currentBowler && (
                <p className="text-muted-foreground mt-0.5 text-xs">
                    Bowler: {displayPlayerName(currentBowler)}
                </p>
            )}
            <div className="mt-2">
                <OverStrip deliveries={currentOverDeliveries} />
            </div>
        </div>
    );
}
