import { Head, usePage } from '@inertiajs/react';
import MatchHomeButton from '@/components/match-home-button';
import { BlockBatsmenPicker } from './components/block-batsmen-picker';
import { BlockCheckpointDialog } from './components/block-checkpoint-dialog';
import { BowlerPicker } from './components/bowler-picker';
import { CompleteWarningDialog } from './components/complete-warning-dialog';
import {
    BattingFiguresTable,
    BowlingFiguresTable,
} from './components/figures-tables';
import { InningsCompleteBanner } from './components/innings-complete-banner';
import { RunPad } from './components/run-pad';
import { ScoreHeader } from './components/score-header';
import { SetupHint } from './components/setup-hint';
import { StrikerPicker } from './components/striker-picker';
import { SyncErrorDialog } from './components/sync-error-dialog';
import { useDeliveryActions } from './hooks/use-delivery-actions';
import { useScoringEngine } from './hooks/use-scoring-engine';
import { useScoringRoster } from './hooks/use-scoring-roster';
import type { ScoringPageProps } from './types';

export default function ScoringIndex(props: ScoringPageProps) {
    const {
        fixture,
        battingSideName,
        bowlingSideName,
        usingGuestBatters,
        usingGuestBowlers,
    } = props;
    const { auth } = usePage().props;
    const isSuperAdmin = auth.user?.role === 'super_admin';
    const canReopenInnings = isSuperAdmin;

    const engine = useScoringEngine(props);
    const roster = useScoringRoster({
        props,
        deliveries: engine.deliveries,
        blockMap: engine.blockMap,
        extraBatters: engine.extraBatters,
        state: engine.state,
        currentOverBowlerIdValue: engine.currentOverBowlerIdValue,
        previousOverBowlerIdValue: engine.previousOverBowlerIdValue,
        fixtureConfig: engine.fixtureConfig,
        sync: engine.sync,
        failedAction: engine.failedAction,
        refreshFromSync: engine.refreshFromSync,
        runFlush: engine.runFlush,
    });
    const actions = useDeliveryActions({
        fixtureConfig: engine.fixtureConfig,
        sync: engine.sync,
        lastUndoneDeliveryRef: engine.lastUndoneDeliveryRef,
        refreshFromSync: engine.refreshFromSync,
        runFlush: engine.runFlush,
        inputsLocked: roster.inputsLocked,
        failedAction: engine.failedAction,
        blockRequiredActive: roster.blockRequiredActive,
        strikerId: roster.strikerId,
        setStrikerId: roster.setStrikerId,
        blockPlayerIds: roster.blockPlayerIds,
        usingGuestBowlers,
        bowlerMode: roster.bowlerMode,
        bowlerForCurrentOver: roster.bowlerForCurrentOver,
        ensureGuestBowler: roster.ensureGuestBowler,
        clearBowlerSelection: roster.clearBowlerSelection,
    });

    return (
        <>
            <Head title={`Score · ${fixture.match_label}`} />

            <MatchHomeButton fixtureId={fixture.id} />

            <BlockBatsmenPicker
                open={roster.blockSelectionOpen}
                blockRequiredActive={roster.blockRequiredActive}
                currentBlockNumber={roster.currentBlockNumber}
                blockSlots={roster.blockSlots}
                availableRosterForBlock={roster.availableRosterForBlock}
                sameRosterTwice={roster.sameRosterTwice}
                canPickBlockPair={roster.canPickBlockPair}
                onOpenChange={(open) => {
                    if (!open && !roster.blockRequiredActive) {
                        roster.closeBlockSelection();
                    }
                }}
                onUpdateSlot={roster.updateBlockSlot}
                onCancel={roster.closeBlockSelection}
                onConfirm={roster.confirmBlockSelection}
            />

            <BlockCheckpointDialog
                open={roster.blockCheckpointActive}
                currentBlockNumber={roster.currentBlockNumber}
                currentBlockPlayers={roster.currentBlockPlayers}
                onContinue={roster.acknowledgeBlockCheckpoint}
            />

            <SyncErrorDialog
                open={engine.showErrorReview}
                failedAction={engine.failedAction}
                failedActionSummary={engine.failedActionSummary()}
                onOpenChange={engine.setShowErrorReview}
                onDiscard={engine.discardFailedAction}
                onRetry={engine.retryFailedAction}
            />

            <CompleteWarningDialog
                open={engine.showCompleteWarning}
                failedAction={engine.failedAction}
                pendingCount={engine.pendingCount}
                onOpenChange={engine.setShowCompleteWarning}
                onDismiss={() => engine.setShowCompleteWarning(false)}
            />

            <div className="mx-auto flex min-h-full w-full max-w-lg flex-col pb-6">
                <ScoreHeader
                    state={engine.state}
                    oversDisplay={engine.oversDisplay}
                    battingSideName={battingSideName}
                    bowlingSideName={bowlingSideName}
                    currentBowler={roster.currentBowler}
                    currentOverDeliveries={engine.currentOverDeliveries}
                    pendingCount={engine.pendingCount}
                    isOnline={engine.isOnline}
                    isFlushing={engine.isFlushing}
                    failedAction={engine.failedAction}
                    onReviewSyncError={() => engine.setShowErrorReview(true)}
                />

                <InningsCompleteBanner
                    state={engine.state}
                    canReopenInnings={canReopenInnings}
                    submitting={engine.submitting}
                    onReopen={engine.reopenInnings}
                />

                <div className="flex flex-col gap-4 px-4 pt-4">
                    {roster.showStrikerPickerUi && (
                        <StrikerPicker
                            showEditBatsmenControl={
                                roster.showEditBatsmenControl
                            }
                            strikerPickRequired={roster.strikerPickRequired}
                            currentBlockPlayers={roster.currentBlockPlayers}
                            strikerId={roster.strikerId}
                            inputsLocked={roster.inputsLocked}
                            onEditBatsmen={roster.openBlockEdit}
                            onSelectStriker={roster.setStrikerId}
                        />
                    )}

                    {roster.showBowlerPickerUi && (
                        <BowlerPicker
                            overNo={roster.overNo}
                            ballsBowledThisOver={roster.ballsBowledThisOver}
                            bowlerSelectResetKey={roster.bowlerSelectResetKey}
                            bowlerMode={roster.bowlerMode}
                            bowlerForCurrentOver={roster.bowlerForCurrentOver}
                            eligibleBowlers={roster.eligibleBowlers}
                            bowlerGuestName={roster.bowlerGuestName}
                            inputsLocked={roster.inputsLocked}
                            resolvingGuestBowler={roster.resolvingGuestBowler}
                            onSelectGuest={roster.selectGuestBowler}
                            onSelectRoster={roster.selectRosterBowler}
                            onGuestNameChange={roster.setBowlerGuestName}
                        />
                    )}

                    <SetupHint
                        setupHint={roster.setupHint}
                        scoringEnabled={roster.scoringEnabled}
                        inputsLocked={roster.inputsLocked}
                        blockRequiredActive={roster.blockRequiredActive}
                    />

                    <RunPad
                        activeExtra={actions.activeExtra}
                        scoringEnabled={roster.scoringEnabled}
                        moreRuns={actions.moreRuns}
                        showOutOptions={actions.showOutOptions}
                        state={engine.state}
                        submitting={engine.submitting}
                        onToggleExtra={actions.toggleExtra}
                        onRecordRun={actions.recordRun}
                        onMoreRunsChange={actions.setMoreRuns}
                        onRecordMoreRuns={actions.recordMoreRuns}
                        onToggleOutOptions={() =>
                            actions.setShowOutOptions((open) => !open)
                        }
                        onRecordOut={actions.recordOut}
                        onEndInnings={() => void engine.endInnings()}
                        onUndo={actions.undoLast}
                    />

                    {!usingGuestBatters && (
                        <BattingFiguresTable figures={roster.battingFigures} />
                    )}

                    {!usingGuestBowlers && (
                        <BowlingFiguresTable figures={roster.bowlingFigures} />
                    )}
                </div>
            </div>
        </>
    );
}

ScoringIndex.layout = {
    breadcrumbs: [
        {
            title: 'Fixtures',
            href: '/fixtures',
        },
        {
            title: 'Score',
            href: '/fixtures',
        },
    ],
};
