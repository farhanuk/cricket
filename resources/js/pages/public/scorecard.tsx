import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    MatchScorecardContent,
    type ScorecardFixture,
    type ScorecardInnings,
    type ScorecardResult,
} from '@/components/match-scorecard-content';
import HomeLayout from '@/layouts/home-layout';
import '../../../css/public.css';

type PageProps = {
    fixture: ScorecardFixture;
    innings: ScorecardInnings[];
    result: ScorecardResult | null;
    matchComplete: boolean;
    backUrl: string;
};

type SharedPageProps = {
    auth: {
        user?: { id: number } | null;
    };
};

export default function PublicScorecard({
    fixture,
    innings,
    result,
    matchComplete,
    backUrl,
}: PageProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const inApp = Boolean(auth?.user);

    const content = (
        <>
            <MatchScorecardContent
                className="public-scorecard"
                fixture={fixture}
                innings={innings}
                result={result}
                matchComplete={matchComplete}
            />

            <p className="mt-8">
                <Link href={backUrl} className="public-show-all">
                    ← Back to stats
                </Link>
            </p>
        </>
    );

    return (
        <>
            <Head title={`Scorecard · ${fixture.match_label}`} />

            {inApp ? (
                <div className="public-shell public-shell--in-app flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                    {content}
                </div>
            ) : (
                content
            )}
        </>
    );
}

PublicScorecard.layout = (page: ReactNode) => <HomeLayout>{page}</HomeLayout>;
