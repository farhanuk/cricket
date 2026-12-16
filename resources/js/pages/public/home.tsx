import { Head } from '@inertiajs/react';
import { useState } from 'react';

type SeasonOption = {
    id: number;
    name: string;
};

type TeamOption = {
    id: number;
    name: string;
};

type StandingRow = {
    team: string;
    played: number;
    won: number;
    lost: number;
    tied: number;
    points: number;
};

type BattingRow = {
    player: string;
    runs: number;
    innings: number;
    strike_rate: number;
    best: number;
    guest?: boolean;
};

type BowlingRow = {
    player: string;
    wickets: number;
    overs: string;
    economy: number;
    guest?: boolean;
};

type PageProps = {
    seasons: SeasonOption[];
    teams: TeamOption[];
    selectedSeasonId: number | null;
    selectedTeamId: number | null;
    standings: StandingRow[];
    batting: BattingRow[];
    bowling: BowlingRow[];
};

function formatSigned(value: number, digits = 0): string {
    const absolute =
        digits > 0 ? Math.abs(value).toFixed(digits) : String(Math.abs(value));

    if (value < 0) {
        return `−${absolute}`;
    }

    return digits > 0 ? value.toFixed(digits) : String(value);
}

function RankBadge({ rank }: { rank: number }) {
    const className =
        rank === 1
            ? 'public-rank is-1'
            : rank === 2 || rank === 3
              ? 'public-rank is-2'
              : 'public-rank';

    return <span className={className}>{rank}</span>;
}

function LeaderboardToggle({
    total,
    expanded,
    onToggle,
}: {
    total: number;
    expanded: boolean;
    onToggle: () => void;
}) {
    if (total <= 10) {
        return null;
    }

    return (
        <button type="button" className="public-show-all" onClick={onToggle}>
            {expanded ? 'Show top 10' : `Show all ${total} players`}
        </button>
    );
}

export default function PublicHome({ standings, batting, bowling }: PageProps) {
    const [showAllBatting, setShowAllBatting] = useState(false);
    const [showAllBowling, setShowAllBowling] = useState(false);

    const topBatter = batting[0] ?? null;
    const topBowler = bowling[0] ?? null;

    const visibleBatting = showAllBatting ? batting : batting.slice(0, 10);
    const visibleBowling = showAllBowling ? bowling : bowling.slice(0, 10);

    return (
        <>
            <Head title="Stats" />

            {(topBatter || topBowler) && (
                <div className="public-leaders">
                    {topBatter && (
                        <article className="public-leader">
                            <div className="public-leader__label">
                                Most runs
                            </div>
                            <div className="public-leader__name">
                                {topBatter.player}
                            </div>
                            <div className="public-leader__stat">
                                <span className="public-leader__value">
                                    {formatSigned(topBatter.runs)}
                                </span>
                                <span className="public-leader__unit">
                                    runs
                                </span>
                            </div>
                            <div className="public-leader__meta">
                                {topBatter.innings} innings ·{' '}
                                {formatSigned(topBatter.strike_rate, 1)} SR ·
                                best {formatSigned(topBatter.best)}
                            </div>
                        </article>
                    )}

                    {topBowler && (
                        <article className="public-leader">
                            <div className="public-leader__label">
                                Most wickets
                            </div>
                            <div className="public-leader__name">
                                {topBowler.player}
                            </div>
                            <div className="public-leader__stat">
                                <span className="public-leader__value">
                                    {formatSigned(topBowler.wickets)}
                                </span>
                                <span className="public-leader__unit">
                                    wickets
                                </span>
                            </div>
                            <div className="public-leader__meta">
                                {topBowler.overs} overs ·{' '}
                                {formatSigned(topBowler.economy, 1)} econ
                            </div>
                        </article>
                    )}
                </div>
            )}

            <section className="public-section">
                <h2 className="public-section__title">Standings</h2>
                <div className="public-table-wrap">
                    {standings.length === 0 ? (
                        <p className="public-empty">No standings yet.</p>
                    ) : (
                        <div className="public-table-scroll">
                            <table className="public-table">
                                <thead>
                                    <tr>
                                        <th>Team</th>
                                        <th className="num">P</th>
                                        <th className="num">W</th>
                                        <th className="num col-hide-sm">L</th>
                                        <th className="num col-hide-sm">T</th>
                                        <th className="num">Pts</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {standings.map((row, index) => {
                                        const rank = index + 1;

                                        return (
                                            <tr
                                                key={row.team}
                                                className={
                                                    rank === 1
                                                        ? 'is-first'
                                                        : undefined
                                                }
                                            >
                                                <td>
                                                    <span className="public-name">
                                                        <RankBadge
                                                            rank={rank}
                                                        />
                                                        <span>{row.team}</span>
                                                    </span>
                                                </td>
                                                <td className="num num-muted">
                                                    {row.played}
                                                </td>
                                                <td className="num">
                                                    {row.won}
                                                </td>
                                                <td className="num num-muted col-hide-sm">
                                                    {row.lost}
                                                </td>
                                                <td className="num num-muted col-hide-sm">
                                                    {row.tied}
                                                </td>
                                                <td className="num num-key">
                                                    {row.points}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </section>

            <section className="public-section">
                <h2 className="public-section__title">Batting leaderboard</h2>
                <div className="public-table-wrap">
                    {batting.length === 0 ? (
                        <p className="public-empty">No batting stats yet.</p>
                    ) : (
                        <>
                            <div className="public-table-scroll">
                                <table className="public-table">
                                    <thead>
                                        <tr>
                                            <th>Player</th>
                                            <th className="num">R</th>
                                            <th className="num">Inns</th>
                                            <th className="num col-hide-sm">
                                                SR
                                            </th>
                                            <th className="num col-hide-sm">
                                                Best
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {visibleBatting.map((row, index) => {
                                            const rank = index + 1;

                                            return (
                                                <tr
                                                    key={`${row.player}-${rank}`}
                                                    className={
                                                        rank === 1
                                                            ? 'is-first'
                                                            : undefined
                                                    }
                                                >
                                                    <td>
                                                        <span className="public-name">
                                                            <RankBadge
                                                                rank={rank}
                                                            />
                                                            <span>
                                                                {row.player}
                                                            </span>
                                                            {row.guest ? (
                                                                <span className="public-guest">
                                                                    guest
                                                                </span>
                                                            ) : null}
                                                        </span>
                                                    </td>
                                                    <td
                                                        className={`num num-key${row.runs < 0 ? ' is-neg' : ''}`}
                                                    >
                                                        {formatSigned(row.runs)}
                                                    </td>
                                                    <td className="num num-muted">
                                                        {row.innings}
                                                    </td>
                                                    <td
                                                        className={`num col-hide-sm${row.strike_rate < 0 ? ' is-neg' : ''}`}
                                                    >
                                                        {formatSigned(
                                                            row.strike_rate,
                                                            1,
                                                        )}
                                                    </td>
                                                    <td
                                                        className={`num col-hide-sm${row.best < 0 ? ' is-neg' : ''}`}
                                                    >
                                                        {formatSigned(row.best)}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            <LeaderboardToggle
                                total={batting.length}
                                expanded={showAllBatting}
                                onToggle={() =>
                                    setShowAllBatting((value) => !value)
                                }
                            />
                        </>
                    )}
                </div>
            </section>

            <section className="public-section">
                <h2 className="public-section__title">Bowling leaderboard</h2>
                <div className="public-table-wrap">
                    {bowling.length === 0 ? (
                        <p className="public-empty">No bowling stats yet.</p>
                    ) : (
                        <>
                            <div className="public-table-scroll">
                                <table className="public-table">
                                    <thead>
                                        <tr>
                                            <th>Player</th>
                                            <th className="num">W</th>
                                            <th className="num">Ov</th>
                                            <th className="num">Econ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {visibleBowling.map((row, index) => {
                                            const rank = index + 1;

                                            return (
                                                <tr
                                                    key={`${row.player}-${rank}`}
                                                    className={
                                                        rank === 1
                                                            ? 'is-first'
                                                            : undefined
                                                    }
                                                >
                                                    <td>
                                                        <span className="public-name">
                                                            <RankBadge
                                                                rank={rank}
                                                            />
                                                            <span>
                                                                {row.player}
                                                            </span>
                                                            {row.guest ? (
                                                                <span className="public-guest">
                                                                    guest
                                                                </span>
                                                            ) : null}
                                                        </span>
                                                    </td>
                                                    <td className="num num-key">
                                                        {row.wickets}
                                                    </td>
                                                    <td className="num num-muted">
                                                        {row.overs}
                                                    </td>
                                                    <td className="num">
                                                        {formatSigned(
                                                            row.economy,
                                                            1,
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            <LeaderboardToggle
                                total={bowling.length}
                                expanded={showAllBowling}
                                onToggle={() =>
                                    setShowAllBowling((value) => !value)
                                }
                            />
                        </>
                    )}
                </div>
            </section>
        </>
    );
}
