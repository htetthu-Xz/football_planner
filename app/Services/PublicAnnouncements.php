<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class PublicAnnouncements
{
    public function query(): Builder
    {
        return DB::table('announcements as a')->join('seasons as s', 's.id', '=', 'a.season_id')
            ->where('a.audience', 'public')->where('a.status', 'published')
            ->whereNotNull('a.published_at')->where('a.published_at', '<=', now())->whereNull('a.withdrawn_at')
            ->select('a.id', 'a.title', 'a.body', 'a.published_at', 's.name as season')
            ->orderByDesc('a.published_at')->orderByDesc('a.id');
    }

    /** @return array<string,mixed> */
    public function summary(stdClass $a): array
    {
        $date = Carbon::parse($a->published_at, 'UTC')->timezone('Asia/Yangon');

        return ['id' => (int) $a->id, 'title' => $a->title, 'excerpt' => Str::limit(Str::squish($a->body), 230),
            'date' => $date->format('d M Y'), 'day' => $date->format('d'), 'month' => $date->format('M Y'),
            'date_iso' => $date->format('Y-m-d'), 'season' => $a->season];
    }

    /** @return list<array<string,mixed>> */
    public function home(): array
    {
        return array_values($this->query()->limit(5)->get()->map(function ($a) {
            $summary = $this->summary($a);

            return ['id' => $summary['id'], 'title' => $summary['title'], 'body' => $summary['excerpt'], 'date' => $summary['date']];
        })->all());
    }
}
