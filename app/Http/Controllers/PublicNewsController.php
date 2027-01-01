<?php

namespace App\Http\Controllers;

use App\Services\PublicAnnouncements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class PublicNewsController extends Controller
{
    public function __construct(private PublicAnnouncements $news) {}

    /** @return array{season:int|null,search:string,page:int} */
    private function filters(Request $request): array
    {
        $year = $request->query('season');
        $search = $request->query('search', '');
        $page = $request->query('page', '1');
        abort_unless(($year === null || (is_string($year) && ctype_digit($year) && DB::table('seasons')->where('id', (int) $year)->exists()))
            && is_string($search) && mb_strlen($search) <= 150 && is_string($page) && ctype_digit($page), 404);

        return ['season' => $year !== null ? (int) $year : null, 'search' => trim($search), 'page' => max(1, (int) $page)];
    }

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $query = $this->news->query()
            ->when($filters['season'] !== null, fn ($q) => $q->where('a.season_id', $filters['season']))
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($q) => $q->whereRaw('LOCATE(?, a.title) > 0', [$filters['search']])->orWhereRaw('LOCATE(?, a.body) > 0', [$filters['search']])));
        $total = (clone $query)->count();
        $perPage = 10;
        $last = max(1, (int) ceil($total / $perPage));
        $filters['page'] = min($last, $filters['page']);
        $latest = $this->news->query()->first();
        $rows = $query->forPage($filters['page'], $perPage)->get()->map(fn ($a) => $this->news->summary($a))->values()->all();

        $response = Inertia::render('PublicNews', ['mode' => 'index', 'filters' => $filters, 'rows' => $rows, 'total' => $total,
            'perPage' => $perPage, 'lastPage' => $last, 'latestId' => $latest ? (int) $latest->id : null,
            'seasons' => DB::table('seasons')->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name']),
            'article' => null, 'related' => []])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function detail(Request $request, int $id): Response
    {
        $filters = $this->filters($request);
        $a = $this->news->query()->where('a.id', $id)->first();
        abort_unless($a !== null, 404);
        $related = $this->news->query()->where('a.id', '<>', $id)->limit(3)->get()->map(fn ($row) => $this->news->summary($row))->values()->all();

        $response = Inertia::render('PublicNews', ['mode' => 'detail', 'filters' => $filters, 'rows' => [], 'total' => 0,
            'perPage' => 10, 'lastPage' => 1, 'latestId' => null, 'seasons' => [],
            'article' => [...$this->news->summary($a), 'body' => $a->body], 'related' => $related])
            ->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
