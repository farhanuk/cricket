import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { ExtraType } from '@/scoring/types';
import type { ScoringState } from '../types';

export function RunPad({
    activeExtra,
    scoringEnabled,
    moreRuns,
    showOutOptions,
    state,
    submitting,
    onToggleExtra,
    onRecordRun,
    onMoreRunsChange,
    onRecordMoreRuns,
    onToggleOutOptions,
    onRecordOut,
    onEndInnings,
    onUndo,
}: {
    activeExtra: ExtraType | null;
    scoringEnabled: boolean;
    moreRuns: string;
    showOutOptions: boolean;
    state: ScoringState;
    submitting: boolean;
    onToggleExtra: (extra: ExtraType) => void;
    onRecordRun: (runs: number) => void;
    onMoreRunsChange: (value: string) => void;
    onRecordMoreRuns: () => void;
    onToggleOutOptions: () => void;
    onRecordOut: (runs: number) => void;
    onEndInnings: () => void;
    onUndo: () => void;
}) {
    return (
        <>
            <div className="grid grid-cols-2 gap-3">
                <Button
                    type="button"
                    variant={activeExtra === 'wide' ? 'default' : 'outline'}
                    disabled={!scoringEnabled}
                    className="min-h-12 text-base"
                    onClick={() => onToggleExtra('wide')}
                >
                    Wide
                </Button>
                <Button
                    type="button"
                    variant={activeExtra === 'no_ball' ? 'default' : 'outline'}
                    disabled={!scoringEnabled}
                    className="min-h-12 text-base"
                    onClick={() => onToggleExtra('no_ball')}
                >
                    No-ball
                </Button>
            </div>

            <div className="grid grid-cols-4 gap-3">
                {[0, 1, 2, 3, 4, 5, 6].map((runs) => (
                    <button
                        key={runs}
                        type="button"
                        disabled={!scoringEnabled}
                        onClick={() => onRecordRun(runs)}
                        className={cn(
                            'bg-primary text-primary-foreground hover:bg-primary/90 min-h-16 rounded-xl text-2xl font-bold transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                        )}
                    >
                        {runs}
                    </button>
                ))}
            </div>

            <div className="flex gap-3">
                <Input
                    type="number"
                    min={-5}
                    max={20}
                    value={moreRuns}
                    disabled={!scoringEnabled}
                    onChange={(event) => onMoreRunsChange(event.target.value)}
                    placeholder="7–20"
                    className="min-h-12 text-lg"
                />
                <Button
                    type="button"
                    disabled={!scoringEnabled || moreRuns === ''}
                    className="min-h-12 px-6"
                    onClick={onRecordMoreRuns}
                >
                    Record
                </Button>
            </div>

            <div className="space-y-3">
                <Button
                    type="button"
                    variant="destructive"
                    disabled={!scoringEnabled}
                    className="min-h-14 w-full text-lg"
                    onClick={onToggleOutOptions}
                >
                    OUT
                </Button>

                {showOutOptions && (
                    <div className="grid grid-cols-5 gap-2">
                        {[-1, -2, -3, -4, -5].map((runs) => (
                            <button
                                key={runs}
                                type="button"
                                disabled={!scoringEnabled}
                                onClick={() => onRecordOut(runs)}
                                className="bg-destructive hover:bg-destructive/90 min-h-14 rounded-xl text-lg font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {runs}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {state.balls_remaining === 0 && !state.is_complete && (
                <div className="rounded-xl border border-green-500/30 bg-green-500/10 px-4 py-4 text-center">
                    <p className="text-muted-foreground mb-3 text-sm">
                        Over limit reached — end the innings when ready.
                    </p>
                    <Button
                        type="button"
                        disabled={submitting}
                        className="min-h-14 w-full bg-green-600 text-lg hover:bg-green-600/90"
                        onClick={onEndInnings}
                    >
                        End innings
                    </Button>
                </div>
            )}

            {!state.is_complete && (
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-14 w-full text-base"
                    onClick={onUndo}
                >
                    Undo last ball
                </Button>
            )}
        </>
    );
}
