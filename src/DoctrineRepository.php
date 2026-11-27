<?php

declare(strict_types=1);

namespace AlexandreBulete\DddDoctrineBridge;

use AlexandreBulete\DddFoundation\Domain\Repository\Comparison;
use AlexandreBulete\DddFoundation\Domain\Repository\PaginatorInterface;
use AlexandreBulete\DddFoundation\Domain\Repository\RepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Webmozart\Assert\Assert;

/**
 * @template T of object
 *
 * @implements RepositoryInterface<T>
 */
abstract class DoctrineRepository implements RepositoryInterface
{
    private ?int $page = null;
    private ?int $itemsPerPage = null;

    private QueryBuilder $queryBuilder;

    /**
     * @param class-string<T> $entityClass
     */
    public function __construct(
        protected EntityManagerInterface $em,
        string $entityClass,
        string $alias,
    ) {
        $this->queryBuilder = $this->em->createQueryBuilder()
            ->select($alias)
            ->from($entityClass, $alias);
    }

    /**
     * @return \Iterator<array-key, T>
     */
    public function getIterator(): \Iterator
    {
        if (null !== $paginator = $this->paginator()) {
            yield from $paginator;

            return;
        }

        yield from $this->results($this->queryBuilder);
    }

    /**
     * @return int<0, max>
     */
    public function count(): int
    {
        return $this->countTotal();
    }

    /**
     * @return PaginatorInterface<T>|null
     */
    public function paginator(): ?PaginatorInterface
    {
        if (null === $this->page || null === $this->itemsPerPage) {
            return null;
        }
        // No DISTINCT: the query selects one root entity and never joins, so a
        // row cannot come back twice. DISTINCT compared every column instead —
        // which PostgreSQL rejects outright for a `json` column. Should joins
        // ever be allowed, a to-many join needs Doctrine's Paginator (ids
        // first, then entities), not a DISTINCT over the whole row.
        $qb = clone $this->queryBuilder;
        $qb->setFirstResult(($this->page - 1) * $this->itemsPerPage);
        $qb->setMaxResults($this->itemsPerPage);

        return new DoctrinePaginator($this->results($qb), $this->countTotal(), $this->page, $this->itemsPerPage);
    }

    /**
     * The query selects the root entity only, so every row is a T — which
     * Doctrine's untyped getResult() cannot tell PHPStan.
     *
     * @return list<T>
     */
    private function results(QueryBuilder $qb): array
    {
        /** @var list<T> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return int<0, max>
     */
    private function countTotal(): int
    {
        $alias = $this->getAlias();

        $countQb = clone $this->queryBuilder;
        $countQb->select("COUNT({$alias})");

        $countQb->resetDQLPart('orderBy');

        $total = $countQb->getQuery()->getSingleScalarResult();
        if (!is_numeric($total) || (int) $total < 0) {
            throw new \UnexpectedValueException(sprintf('COUNT() returned %s.', get_debug_type($total)));
        }

        return (int) $total;
    }

    /**
     * @return static
     */
    public function withoutPagination(): static
    {
        $cloned = clone $this;
        $cloned->page = null;
        $cloned->itemsPerPage = null;

        return $cloned;
    }

    /**
     * @return static
     */
    public function withPagination(int $page, int $itemsPerPage): static
    {
        Assert::positiveInteger($page);
        Assert::positiveInteger($itemsPerPage);

        $cloned = clone $this;
        $cloned->page = $page;
        $cloned->itemsPerPage = $itemsPerPage;

        return $cloned;
    }

    /**
     * @param array<string, mixed> $filter field => value, or field => {type, value};
     *                                     a field of an embeddable is `target.kind`
     *
     * @return static
     */
    public function filter(array $filter): static
    {
        $cloned = clone $this;

        foreach ($filter as $key => $criterion) {
            $criterion = Comparison::parse($criterion);

            // A blank value means "filter left blank" and is skipped — except
            // for null-ness assertions, whose whole point is to carry no operand.
            if (Comparison::isBlank($criterion)) {
                continue;
            }

            // The key comes from a request (grid criteria): a field path, nothing else.
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/', $key) !== 1) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a field to filter on.', $key));
            }

            $cloned->queryBuilder = (new ComparisonBuilder($cloned->queryBuilder))
                ->build($criterion['type'], sprintf('%s.%s', $cloned->getAlias(), $key), str_replace('.', '_', $key), $criterion['value']);
        }

        return $cloned;
    }

    /**
     * @return static
     */
    public function orderBy(string $field, string $direction): static
    {
        Assert::notEmpty($field);
        Assert::notEmpty($direction);
        Assert::oneOf($direction, ['asc', 'desc']);

        $cloned = clone $this;

        if (!str_contains($field, '.')) {
            $alias = $cloned->getAlias();
            $field = "{$alias}.{$field}";
        }

        $cloned->queryBuilder->addOrderBy($field, $direction);

        return $cloned;
    }

    /**
     * A clone restricted by a condition the filter vocabulary cannot express —
     * an OR across fields, a subquery. For subclasses, which own their
     * queries; the constraint receives the query builder and the root alias.
     *
     * @param \Closure(QueryBuilder, string): void $constraint
     */
    protected function constrained(\Closure $constraint): static
    {
        $cloned = clone $this;
        $constraint($cloned->queryBuilder, $cloned->getAlias());

        return $cloned;
    }

    private function getAlias(): string
    {
        return $this->queryBuilder->getRootAliases()[0];
    }

    protected function query(): QueryBuilder
    {
        return clone $this->queryBuilder;
    }

    protected function __clone()
    {
        $this->queryBuilder = clone $this->queryBuilder;
    }
}

