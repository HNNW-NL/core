<?php

namespace App\Module\Admin\Service\Paginate\Adapters;

use Doctrine\ORM\QueryBuilder;
use Override;

class CursorAdapter extends PaginateAdapter{

    #[Override]
    public function initialize(
        \Doctrine\ORM\EntityRepository $repository,
        array $where,
        array $orderBy,
        int $limit = 20
    ) {
        if (
            array_keys($orderBy) !== ['id']
            || !in_array(strtoupper($orderBy['id']), ['ASC', 'DESC'], true)
        ) {
            throw new \InvalidArgumentException(
                'Cursor pagination requires exclusive ID sorting. Use OffsetMode otherwise.'
            );
        }

        parent::initialize($repository, $where, $orderBy, $limit);
    }


    #[Override]
    protected function fetchItems(?string $link = null)
    {
        $this->hasFetched = true;
        $this->prevLink = $link;
        $cursor = null;
        $isForward = true;
        if($link != null)
        {
            parse_str($link , $output);
            $cursor = $output['id'] ?? null;
            $direction = $output['forward'] ?? null;

            if (
                !is_string($cursor)
                || $cursor === ''
                || strlen($cursor) > 128
                || !in_array($direction, ['true', 'false'], true)
            ) {
                throw new \InvalidArgumentException('Invalid pagination cursor');
            }

            $isForward = $direction === 'true';
        }

        $qb = $this->repository->createQueryBuilder('q');
        $qb->setMaxResults($this->limit);

        if($cursor)
        {
            $compare = $this->cursorComparison($isForward);
            $qb->andWhere('q.id '.$compare.' :cursorId')->setParameter(
                'cursorId',
                \Symfony\Component\Uid\Ulid::fromString($cursor),
                \Symfony\Bridge\Doctrine\Types\UlidType::NAME
            );
        }

        $this->addWhere($qb);
        $this->addOrder($qb,!$isForward);

        $this->cachedItems = $qb->getQuery()->getResult();

        if (!$isForward) {
            $this->cachedItems = array_reverse($this->cachedItems);
        }

        if ($this->cachedItems === []) {
            $this->links['next'] = null;
            $this->links['prev'] = null;
            return;
        }

        $first = $this->cachedItems[0];
        $last = $this->cachedItems[array_key_last($this->cachedItems)];

        $this->links['next'] = $this->getNextPageLink(
            (string) $last->getId()
        );

        $this->links['prev'] = $this->getPrevPageLink(
            (string) $first->getId()
        );
    }

    #[Override]
    protected function getNextPageLink(string $cursor) : ?string
    {
        $qb = $this->repository->createQueryBuilder('q');
        $qb->setMaxResults(1);

        if($cursor)
        {
            $qb->andWhere('q.id '.$this->cursorComparison(true).' :cursorId')->setParameter(
                'cursorId',
                \Symfony\Component\Uid\Ulid::fromString($cursor),
                \Symfony\Bridge\Doctrine\Types\UlidType::NAME
            );
        }

        $this->addWhere($qb);
        $this->addOrder($qb);

        $results = $qb->getQuery()->getResult();
        return (count($results) > 0) ? "forward=true&id=".$cursor: null;
    }

    #[Override]
    protected function getPrevPageLink(string $cursor) : ?string
    {
        $qb = $this->repository->createQueryBuilder('q');
        $qb->setMaxResults(1);

        if($cursor)
        {
            $qb->andWhere('q.id '.$this->cursorComparison(false).' :cursorId')->setParameter(
                'cursorId',
                \Symfony\Component\Uid\Ulid::fromString($cursor),
                \Symfony\Bridge\Doctrine\Types\UlidType::NAME
            );
        }

        $this->addWhere($qb);
        $this->addOrder($qb,true);

        $results = $qb->getQuery()->getResult();
        return (count($results) > 0) ?  "forward=false&id=".$cursor : null;
    }

    #[Override]
    protected function addOrder(QueryBuilder $qb, bool $inverse = false)
    {
        foreach($this->orderBy as $key => $value)
        {
            if($inverse)
            {
                $value = strtoupper($value) == 'ASC' ? 'DESC' : 'ASC';
            }
            $qb->addOrderBy('q.'.$key,$value);
        }
    }

    private function cursorComparison(bool $forward): string
    {
        $descending = strtoupper(
            $this->orderBy['id'] ?? 'ASC'
        ) === 'DESC';

        return $forward !== $descending ? '>' : '<';
    }
}