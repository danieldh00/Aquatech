<?php

namespace App\Domains\Website\SearchConsole;

use App\Domains\Website\Statistics\PageView;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** The figures of Google Search Console, with for every page the way to its form. */
final readonly class GoogleFiguresController
{
    public function __construct(private SearchConsoleApi $google, private SearchFigures $figures, private IndexStatus $index, private SearchPages $pages) {}

    /** GET /api/website/figures/google. Can take a few seconds: that long Google needs. */
    public function show(): JsonResponse
    {
        $isConnected = $this->google->site() !== '';
        $report = $error = null;
        if ($isConnected) {
            try {
                $report = $this->report();
            } catch (SearchConsoleFailed $failed) {
                $error = $failed->getMessage();
            }
        }

        return new JsonResponse([
            'site' => $this->google->site(),
            'checked' => $isConnected ? $this->checked() : null,
            'report' => $report,
            'error' => $error,
            'pages' => $isConnected ? $this->pages() : [],
        ]);
    }

    /** POST /api/website/figures/google/index: asks Google for the next few pages. The screen calls this until nothing is left. */
    public function index(): JsonResponse
    {
        return new JsonResponse(['left' => $this->index->next()]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws SearchConsoleFailed
     */
    private function report(): array
    {
        ['searches' => $searches] = $report = $this->figures->report();
        $targets = new SearchTargets($this->pages->all(), $searches);
        unset($report['searches']);

        return [...$report, 'queries' => array_map(static fn (array $row): array => [...$row, 'page' => $targets->page($row['name'])], $report['queries'])];
    }

    /** When the index was last asked for, or null. */
    private function checked(): ?string
    {
        $times = array_column($this->index->known(), 'checkedAt');

        return $times === [] ? null : CarbonImmutable::createFromTimestamp(max($times), PageView::ZONE)->format('d-m-Y H:i');
    }

    /** @return list<array<string, mixed>> */
    private function pages(): array
    {
        $known = $this->index->known();
        $pages = [];
        foreach ($this->pages->all() as $key => $page) {
            $status = $known[$key] ?? null;
            $pages[] = [
                'key' => $key,
                'label' => $page['label'],
                'kind' => $page['kind'],
                'id' => $page['id'],
                'index' => $status === null ? null : ['indexed' => $status['indexed'], 'state' => $status['state'], 'crawled' => $status['crawled']],
            ];
        }

        return $pages;
    }
}
