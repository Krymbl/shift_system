<?php

declare(strict_types=1);

namespace App\Common\Autocomplete\Http;

use App\Common\Autocomplete\Dto\AutocompleteQueryDto;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final readonly class AutocompleteHttpHelper
{
    //todo вынести все с autocomplete из common в common/autocomplete
    public function __construct(
        #[Autowire('%app.autocomplete.page_size%')]
        private int $pageSize,
        #[Autowire('%app.autocomplete.max_pages%')]
        private int $maxPages,
    ) {
    }

    public function query(Request $request): AutocompleteQueryDto
    {
        $page = $this->getPageNumber($request);

        return new AutocompleteQueryDto(
            mb_trim($request->query->getString('query')),
            ($page - 1) * $this->pageSize,
            $this->pageSize + 1,
        );
    }

    /** @param list<array{value: string, text: string}> $results */
    public function response(Request $request, array $results): JsonResponse
    {
        $page = $this->getPageNumber($request);
        $next = null;

        if (count($results) > $this->pageSize) {
            array_pop($results);

            if ($page < $this->maxPages) {
                $params = $request->query->all();
                $params['page'] = $page + 1;

                $next = $request->getBaseUrl() . $request->getPathInfo()
                    . '?' . http_build_query($params);
            }
        }

        return new JsonResponse([
            'results' => $results,
            'next_page' => $next,
        ], headers: ['Cache-Control' => 'no-store']);
    }

    private function getPageNumber(Request $request): int
    {
        return max(1, min($request->query->getInt('page', 1), $this->maxPages));
    }
}
