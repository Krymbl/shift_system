<?php

declare(strict_types=1);

namespace App\Common\Trait\Repository;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Window;
use Doctrine\ORM\Tools\Pagination\WindowPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\Attribute\Required;

trait PaginationTrait
{
    private readonly int $pageSize;

    #[Required]
    public function setPageSize(
        #[Autowire('%app.pagination.page_size%')]
        int $pageSize,
    ): void {
        $this->pageSize = $pageSize;
    }

    private function paginate(QueryBuilder $query, int $page, bool $fetchJoinCollection = false): WindowPage
    {
        $page = max(1, min($page, intdiv(PHP_INT_MAX, $this->pageSize)));
        $window = Window::fromPageNumberAndSize($page, $this->pageSize);
        $paginator = new OffsetPaginator(fetchJoinCollection: $fetchJoinCollection);
        $result = $paginator->paginate($query, $window);

        return $page > $result->getPageCount()
            ? $paginator->paginate($query, $result->getLastWindow())
            : $result;
    }

    private function emptyPage(): WindowPage
    {
        return new WindowPage([], 0, Window::fromPageNumberAndSize(1, $this->pageSize));
    }
}
