import { router } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type SeasonOption = {
    id: number;
    name: string;
};

type SeasonFilterProps = {
    seasons: SeasonOption[];
    selectedSeasonId: number | null;
    allowAll?: boolean;
    url: string;
};

export default function SeasonFilter({
    seasons,
    selectedSeasonId,
    allowAll = false,
    url,
}: SeasonFilterProps) {
    if (seasons.length <= 1 && !allowAll) {
        return null;
    }

    const value =
        selectedSeasonId === null && allowAll
            ? 'all'
            : selectedSeasonId !== null
              ? String(selectedSeasonId)
              : undefined;

    return (
        <div className="flex items-center gap-2">
            <Label htmlFor="season-filter" className="sr-only">
                Season
            </Label>
            <Select
                value={value}
                onValueChange={(next) => {
                    router.get(
                        url,
                        next === 'all' ? { season: 'all' } : { season: next },
                        {
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                        },
                    );
                }}
            >
                <SelectTrigger id="season-filter" className="w-[220px]">
                    <SelectValue placeholder="Select season" />
                </SelectTrigger>
                <SelectContent>
                    {allowAll && (
                        <SelectItem value="all">All seasons</SelectItem>
                    )}
                    {seasons.map((season) => (
                        <SelectItem key={season.id} value={String(season.id)}>
                            {season.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
