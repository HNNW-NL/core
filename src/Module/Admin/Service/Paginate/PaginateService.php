<?php

namespace App\Module\Admin\Service\Paginate;

use App\Module\Admin\Service\Paginate\Adapters\PaginateAdapterInterface;
use App\Module\Admin\Service\Paginate\Adapters\CursorAdapter;
use App\Module\Admin\Service\Paginate\Adapters\OffsetAdapter;
use App\Module\Admin\Service\Paginate\Adapters\PaginateAdapterMode;
use App\Module\Admin\Service\Paginate\Attributes\Join;
use App\Module\Admin\Service\Paginate\Attributes\Where;
use BadFunctionCallException;
use DateTimeInterface;
use Doctrine\ORM\EntityRepository;
use LogicException;
use ReflectionProperty;
use UnexpectedValueException;

class PaginateService
{

    /**
    * @var ?EntityRepository $repository repository of entity
    */
    private ?EntityRepository $repository = null;

    /**
     * @var int $limit amount of results per page
     */
    private int $limit = 20;
    /**
     * @var array $where multi array of where and join conditions
     */
    private array $where = [[],[]];
    /**
     * @var array $orderBy how results are ordered
     */
    private ?array $orderBy = null;

    private PaginateAdapterInterface $adapter;

    private PaginateAdapterMode $mode;

    private bool $isInitialized = false;

    public function __construct(
    ) {
        $this->adapter = new CursorAdapter();
        $this->mode = PaginateAdapterMode::CursorMode;
    }

    /**
     * @param EntityRepository $repository repository of entity that should be paginate
     * @param mixed $where object which detriments which colums in the database are search
     * @param array $orderBy key column to sort value is direction (asc of desc)
     * @param int $limit amount pof results returned per page
     */
    public function paginate(EntityRepository $repository,mixed $where,array $orderBy,int $limit = 20)
    {
        $this->repository = $repository;
        $this->limit = $limit;
        $this->where = (is_array($where)) ? $where : $this->toWhereArray($where);
        if ($repository->getClassName() === \App\Entity\Account\Account::class) {
            $condition = [null, 'IS NULL', 'q', 'deletedAt', null];

            if (!in_array($condition, $this->where[0], true)) {
                $this->where[0][] = $condition;
            }
        }

        $this->orderBy = $orderBy;
        $this->isInitialized = true;
        $this->adapter->initialize($this->repository,$this->where,$this->orderBy,$this->limit);
    }

    public function setMode(PaginateAdapterMode $mode)
    {
        if($mode == $this->mode)
        {
            return;
        }
        $this->mode = $mode;
        switch ($mode) {
            case PaginateAdapterMode::CursorMode:
                $this->adapter = new CursorAdapter();
                break;
            case PaginateAdapterMode::OffsetMode:
                $this->adapter = new OffsetAdapter();
                break;
            default:
                throw new UnexpectedValueException("Unexpected value of mode");
        }
        $this->isInitialized = false;

    }


    /**
     * @param ?string $link link of the paget to return if null returns first page
     */
    public function getPage(?string $link = null) : array
    {
        if(!$this->isInitialized)
        {
            throw new LogicException("PaginateService is not initialized call the method 'paginate' first");
        }
        return $this->adapter->getPage($link);
    }

    /**
     * returns the where condition used to create the current pagination
     * @return array current in use where condition
     */
    public function getWhere() :array
    {
        return $this->where;
    }

    /**
     * Return if there exist a next page
     * @return bool bool if next page exist
     */
    public function hasNextPage() : bool
    {
        return $this->adapter->hasNextPage();
    }

    /**
     * Returns if there exist a previous page
     * @return bool bool if previous page exist
     */
    public function hasPrevPage() : bool
    {
        return $this->adapter->hasPrevPage();
    }

    /**
     * Returns links to all pages that can be navigated to from last page
     * @return array links of all pages
     */
    public function getLinks(): array
    {
        return $this->adapter->getLinks();
    }

    private function toWhereArray(object $where): array
    {
        $whereArray = [[], []];

        foreach ($where as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $property = new ReflectionProperty($where::class, $key);
            $joinAttributes = $property->getAttributes(Join::class);
            $whereAttributes = $property->getAttributes(Where::class);

            $alias = 'q';
            $compare = '=';
            $type = null;

            if ($joinAttributes !== []) {
                $join = $joinAttributes[0]->newInstance();

                if (!is_object($value) || !method_exists($value, 'getId')) {
                    throw new BadFunctionCallException(
                        "Expected an entity with a getId() method"
                    );
                }

                $alias = $join->table;
                $whereArray[1][$join->column] = $alias;

                $value = $value->getId();
                $key = 'id';
            } elseif ($whereAttributes !== []) {
                $attribute = $whereAttributes[0]->newInstance();
                $key = $attribute->column;
                $compare = $attribute->compare;
            }

            if ($value instanceof DateTimeInterface) {
                if ($key === 'id' && in_array($compare, ['>=', '<='], true)) {
                    $value = $this->createUlidBoundary(
                        $value,
                        $compare === '<='
                    );
                    $type = 'ulid';
                } else {
                    $value = $value->format('Y-m-d\TH:i:s.uP');
                    $type = 'datetime_immutable';
                }
            } else {
                if (is_object($value) && method_exists($value, 'getId')) {
                    $value = $value->getId();
                }

                if ($value instanceof \Symfony\Component\Uid\Ulid) {
                    $value = (string) $value;
                    $type = 'ulid';
                } elseif (is_object($value)) {
                    $value = (string) $value;
                }
            }

            $whereArray[0][] = [
                $value,
                $compare,
                $alias,
                $key,
                $type,
            ];
        }

        return $whereArray;
    }

    private function createUlidBoundary(
        DateTimeInterface $date,
        bool $upper
    ): string {
        $milliseconds = ((int) $date->format('U') * 1000)
            + (int) $date->format('v');

        if ($milliseconds < 0 || $milliseconds > 281474976710655) {
            throw new \InvalidArgumentException(
                'Date is outside the supported ULID timestamp range.'
            );
        }

        $hex = str_pad(
            dechex($milliseconds),
            12,
            '0',
            STR_PAD_LEFT
        );

        $hex .= str_repeat($upper ? 'f' : '0', 20);

        return (string) \Symfony\Component\Uid\Ulid::fromString(
            substr($hex, 0, 8).'-'.
            substr($hex, 8, 4).'-'.
            substr($hex, 12, 4).'-'.
            substr($hex, 16, 4).'-'.
            substr($hex, 20, 12)
        );
    }
}
