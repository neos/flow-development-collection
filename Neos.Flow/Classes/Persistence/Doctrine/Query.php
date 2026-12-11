<?php

namespace Neos\Flow\Persistence\Doctrine;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Log\ThrowableStorageInterface;
use Neos\Flow\Log\Utility\LogEnvironment;
use Neos\Flow\Persistence\Doctrine\Exception\DatabaseConnectionException;
use Neos\Flow\Persistence\Doctrine\Exception\DatabaseException;
use Neos\Flow\Persistence\Doctrine\Exception\DatabaseStructureException;
use Neos\Flow\Persistence\Exception\InvalidQueryException;
use Neos\Flow\Persistence\QueryInterface;
use Neos\Flow\Persistence\QueryResultInterface;
use Neos\Utility\Unicode\Functions as UnicodeFunctions;
use Psr\Log\LoggerInterface;

/**
 * A Query class for Doctrine 2
 * @template T of object
 * @implements QueryInterface<T>
 * @api
 */
class Query implements QueryInterface
{
    /**
     * @var class-string<T>
     */
    protected $entityClassName;

    /**
     * @Flow\Inject(name="Neos.Flow:SystemLogger")
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @Flow\Inject
     * @var ThrowableStorageInterface
     */
    protected $throwableStorage;

    /**
     * @var QueryBuilder
     */
    protected $queryBuilder;

    /**
     * @var EntityManagerInterface
     */
    protected $entityManager;

    /**
     * @var array<mixed>
     */
    protected $settings;

    /**
     * @var mixed
     */
    protected $constraint;

    /**
     * @var array<string,QueryInterface::ORDER_ASCENDING|QueryInterface::ORDER_DESCENDING>
     */
    protected $orderings = [];

    /**
     * @var int|null
     */
    protected $limit;

    /**
     * @var boolean
     */
    protected $distinct = false;

    /**
     * @var int|null
     */
    protected $offset;

    /**
     * @var integer
     */
    protected $parameterIndex = 1;

    /**
     * @var ArrayCollection<int, Parameter>
     */
    protected $parameters;

    /**
     * @var ?array<string,string>
     */
    protected $joins;

    /**
     * @var integer
     */
    protected $joinAliasCounter = 0;

    /**
     * @var bool
     */
    protected $cacheResult = false;

    /**
     * @param class-string<T> $entityClassName
     */
    public function __construct($entityClassName)
    {
        $this->entityClassName = $entityClassName;
    }

    /**
     * @param EntityManagerInterface $entityManager
     * @return void
     */
    public function injectEntityManager(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
        $this->queryBuilder = $entityManager->createQueryBuilder()->select('e')->from($this->entityClassName, 'e');
    }

    /**
     * Injects the Flow settings, the persistence part is kept
     * for further use.
     *
     * @param array<string,mixed> $settings
     * @return void
     */
    public function injectSettings(array $settings): void
    {
        $this->settings = $settings['persistence'];
    }

    /**
     * @param LoggerInterface $logger
     */
    public function injectLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * Returns the type this query cares for.
     *
     * @return class-string<T>
     * @api
     */
    public function getType(): string
    {
        return $this->entityClassName;
    }

    /**
     * Executes the query and returns the result.
     *
     * @param bool $cacheResult If the Doctrine result cache should be used
     * @return QueryResultInterface<T> The query result
     * @api
     */
    public function execute(bool $cacheResult = false): QueryResultInterface
    {
        $this->cacheResult = $cacheResult;
        return new QueryResult($this);
    }

    /**
     * Gets the results of this query as array.
     *
     * Really executes the query on the database.
     * This should only ever be executed from the QueryResult class.
     *
     * @return mixed result set
     * @throws DatabaseException
     * @throws DatabaseConnectionException
     * @throws DatabaseStructureException
     */
    public function getResult()
    {
        try {
            $query = $this->queryBuilder->getQuery();
            if ($this->cacheResult === true || $this->settings['cacheAllQueryResults']) {
                $query->enableResultCache();
            }
            return $query->getResult();
        } catch (ORMException $ormException) {
            $message = $this->throwableStorage->logThrowable($ormException);
            $this->logger->error($message, LogEnvironment::fromMethodName(__METHOD__));
            return [];
        } catch (DBALException $dbalException) {
            $message = $this->throwableStorage->logThrowable($dbalException);
            $this->logger->debug($message);

            if (stripos($dbalException->getMessage(), 'no database selected') !== false) {
                $message = 'No database name was specified in the configuration.';
                $exception = new DatabaseConnectionException($message, $dbalException->getCode(), $dbalException);
            } elseif (stripos($dbalException->getMessage(), 'table') !== false && stripos($dbalException->getMessage(), 'not') !== false && stripos($dbalException->getMessage(), 'exist') !== false) {
                $message = 'A table or view seems to be missing from the database.';
                $exception = new DatabaseStructureException($message, $dbalException->getCode(), $dbalException);
            } else {
                $message = 'An error occurred in the Database Abstraction Layer.';
                $exception = new DatabaseException($message, $dbalException->getCode(), $dbalException);
            }

            throw $exception;
        } catch (\PDOException $pdoException) {
            $message = $this->throwableStorage->logThrowable($pdoException);
            $this->logger->error($message, LogEnvironment::fromMethodName(__METHOD__));

            if (stripos($pdoException->getMessage(), 'unknown database') !== false
                || (stripos($pdoException->getMessage(), 'database') !== false && strpos($pdoException->getMessage(), 'not') !== false && strpos($pdoException->getMessage(), 'exist') !== false)) {
                $message = 'The database which was specified in the configuration does not exist.';
                $exception = new DatabaseConnectionException($message, $pdoException->getCode(), $pdoException);
            } elseif (stripos($pdoException->getMessage(), 'access denied') !== false
                || stripos($pdoException->getMessage(), 'connection refused') !== false) {
                $message = 'The database username / password specified in the configuration seem to be wrong.';
                $exception = new DatabaseConnectionException($message, $pdoException->getCode(), $pdoException);
            } else {
                $message = 'An error occurred while using the PDO Driver: ' . $pdoException->getMessage();
                $exception = new DatabaseException($message, $pdoException->getCode(), $pdoException);
            }

            throw $exception;
        }
    }

    /**
     * Returns the query result count
     *
     * @return integer The query result count
     * @throws DatabaseConnectionException
     * @api
     */
    public function count(): int
    {
        try {
            $originalQuery = $this->queryBuilder->getQuery();
            $dqlQuery = clone $originalQuery;
            $dqlQuery->setParameters($originalQuery->getParameters());
            $dqlQuery->setHint(\Doctrine\ORM\Query::HINT_CUSTOM_TREE_WALKERS, [CountWalker::class]);
            $offset = $dqlQuery->getFirstResult();
            $limit = $dqlQuery->getMaxResults();
            if ($offset !== 0) {
                $dqlQuery->setFirstResult(null);
            }
            $numberOfResults = (int)$dqlQuery->getSingleScalarResult();
            if ($offset !== 0) {
                $numberOfResults = max(0, $numberOfResults - $offset);
            }
            if ($limit !== null) {
                $numberOfResults = min($numberOfResults, $limit);
            }
            return $numberOfResults;
        } catch (ORMException $ormException) {
            $message = $this->throwableStorage->logThrowable($ormException);
            $this->logger->error($message, LogEnvironment::fromMethodName(__METHOD__));
            return 0;
        } catch (\PDOException $pdoException) {
            throw new DatabaseConnectionException($pdoException->getMessage(), (int)$pdoException->getCode(), $pdoException);
        }
    }

    /**
     * Sets the property names to order the result by. Expected like this:
     * array(
     *  'foo' => \Neos\Flow\Persistence\QueryInterface::ORDER_ASCENDING,
     *  'bar' => \Neos\Flow\Persistence\QueryInterface::ORDER_DESCENDING
     * )
     *
     * @param array<string,QueryInterface::ORDER_ASCENDING|QueryInterface::ORDER_DESCENDING> $orderings The property names to order by
     * @return QueryInterface<T>
     * @api
     */
    public function setOrderings(array $orderings): QueryInterface
    {
        $this->orderings = $orderings;
        $this->queryBuilder->resetDQLPart('orderBy');
        foreach ($this->orderings as $propertyName => $order) {
            $this->queryBuilder->addOrderBy($this->getPropertyNameWithAlias($propertyName), $order);
        }
        return $this;
    }

    /**
     * Returns the property names to order the result by, like this:
     * array(
     *  'foo' => \Neos\Flow\Persistence\QueryInterface::ORDER_ASCENDING,
     *  'bar' => \Neos\Flow\Persistence\QueryInterface::ORDER_DESCENDING
     * )
     *
     * @return array<string,QueryInterface::ORDER_ASCENDING|QueryInterface::ORDER_DESCENDING>
     * @api
     */
    public function getOrderings(): array
    {
        return $this->orderings;
    }

    /**
     * Sets the maximum size of the result set to limit. Returns $this to allow
     * for chaining (fluid interface)
     *
     * @param integer|null $limit
     * @return QueryInterface<T>
     * @api
     */
    public function setLimit(?int $limit): QueryInterface
    {
        $this->limit = $limit;
        $this->queryBuilder->setMaxResults($limit);
        return $this;
    }

    /**
     * Returns the maximum size of the result set to limit.
     *
     * @return integer
     * @api
     */
    public function getLimit(): ?int
    {
        return $this->limit;
    }

    /**
     * Sets the DISTINCT flag for this query.
     *
     * @param boolean $distinct
     * @return QueryInterface<T>
     * @api
     */
    public function setDistinct(bool $distinct = true): QueryInterface
    {
        $this->distinct = $distinct;
        $this->queryBuilder->distinct($distinct);
        return $this;
    }

    /**
     * Returns the DISTINCT flag for this query.
     *
     * @return boolean
     * @api
     */
    public function isDistinct(): bool
    {
        return $this->distinct;
    }

    /**
     * Sets the start offset of the result set to offset. Returns $this to
     * allow for chaining (fluid interface)
     *
     * @param integer|null $offset
     * @return QueryInterface<T>
     * @api
     */
    public function setOffset(?int $offset): QueryInterface
    {
        $this->offset = $offset;
        $this->queryBuilder->setFirstResult($offset);
        return $this;
    }

    /**
     * Returns the start offset of the result set.
     *
     * @return integer
     * @api
     */
    public function getOffset(): ?int
    {
        return $this->offset;
    }

    /**
     * The constraint used to limit the result set. Returns $this to allow
     * for chaining (fluid interface)
     *
     * @param object|string $constraint Some constraint, depending on the backend
     * @return QueryInterface<T>
     * @api
     */
    public function matching($constraint): QueryInterface
    {
        $this->constraint = $constraint;
        $this->queryBuilder->where($constraint);
        return $this;
    }

    /**
     * Gets the constraint for this query.
     *
     * @return object the constraint, or null if none
     * @api
    */
    public function getConstraint()
    {
        return $this->constraint;
    }

    /**
     * Performs a logical conjunction of the two given constraints. The method
     * takes one or more constraints and concatenates them with a boolean AND.
     * It also accepts a single array of constraints to be concatenated.
     *
     * @param mixed $constraint1 The first of multiple constraints or an array of constraints.
     * @return object
     * @api
     */
    public function logicalAnd(mixed $constraint1, mixed ...$constraints)
    {
        if (is_array($constraint1)) {
            $constraints = $constraint1;
        } else {
            $constraints = [$constraint1, ...$constraints];
        }
        return $this->queryBuilder->expr()->andX(...$constraints);
    }

    /**
     * Performs a logical disjunction of the two given constraints. The method
     * takes one or more constraints and concatenates them with a boolean OR.
     * It also accepts a single array of constraints to be concatenated.
     *
     * @param mixed $constraint1 The first of multiple constraints or an array of constraints.
     * @return object
     * @api
     */
    public function logicalOr(mixed $constraint1, mixed ...$constraints)
    {
        if (is_array($constraint1)) {
            $constraints = $constraint1;
        } else {
            $constraints = [$constraint1, ...$constraints];
        }
        return $this->queryBuilder->expr()->orX(...$constraints);
    }

    /**
     * Performs a logical negation of the given constraint
     *
     * @param object|string $constraint Constraint to negate
     * @return object
     * @api
     */
    public function logicalNot($constraint)
    {
        return $this->queryBuilder->expr()->not($constraint);
    }

    /**
     * Returns an equals criterion used for matching objects against a query.
     *
     * It matches if the $operand equals the value of the property named
     * $propertyName. If $operand is NULL a strict check for NULL is done. For
     * strings the comparison can be done with or without case-sensitivity.
     *
     * Note: case-sensitivity is only possible if the database supports it. E.g.
     * if you are using MySQL with a case-insensitive collation you will not be able
     * to test for case-sensitive equality (the other way around works, because we
     * compare lowercased values).
     *
     * @param string $propertyName The name of the property to compare against
     * @param mixed $operand The value to compare with
     * @param boolean $caseSensitive Whether the equality test should be done case-sensitive for strings
     * @return Comparison|string
     * @api
     */
    public function equals(string $propertyName, $operand, bool $caseSensitive = true)
    {
        $aliasedPropertyName = $this->getPropertyNameWithAlias($propertyName);
        if ($operand === null) {
            return $this->queryBuilder->expr()->isNull($aliasedPropertyName);
        }

        if ($caseSensitive === true) {
            return $this->queryBuilder->expr()->eq($aliasedPropertyName, $this->getParamNeedle($operand));
        }

        return $this->queryBuilder->expr()->eq($this->queryBuilder->expr()->lower($aliasedPropertyName), $this->getParamNeedle(UnicodeFunctions::strtolower($operand)));
    }

    /**
     * Returns a like criterion used for matching objects against a query.
     * Matches if the property named $propertyName is like the $operand, using
     * standard SQL wildcards.
     *
     * @param string $propertyName The name of the property to compare against
     * @param string $operand The value to compare with
     * @param boolean $caseSensitive Whether the matching should be done case-sensitive
     * @return object
     * @api
     */
    public function like(string $propertyName, string $operand, bool $caseSensitive = true)
    {
        $aliasedPropertyName = $this->getPropertyNameWithAlias($propertyName);
        if ($caseSensitive === true) {
            return $this->queryBuilder->expr()->like($aliasedPropertyName, $this->getParamNeedle($operand));
        }

        return $this->queryBuilder->expr()->like($this->queryBuilder->expr()->lower($aliasedPropertyName), $this->getParamNeedle(UnicodeFunctions::strtolower($operand)));
    }

    /**
     * Returns a "contains" criterion used for matching objects against a query.
     * It matches if the multivalued property contains the given operand.
     *
     * If NULL is given as $operand, there will never be a match!
     *
     * @param string $propertyName The name of the multivalued property to compare against
     * @param mixed $operand The value to compare with
     * @return string
     * @api
     */
    public function contains(string $propertyName, $operand)
    {
        return '(' . $this->getParamNeedle($operand) . ' MEMBER OF ' . $this->getPropertyNameWithAlias($propertyName) . ')';
    }

    /**
     * Returns an "isEmpty" criterion used for matching objects against a query.
     * It matches if the multivalued property contains no values or is NULL.
     *
     * @param string $propertyName The name of the multivalued property to compare against
     * @return string
     * @api
     */
    public function isEmpty(string $propertyName)
    {
        return '(' . $this->getPropertyNameWithAlias($propertyName) . ' IS EMPTY)';
    }

    /**
     * Returns an "in" criterion used for matching objects against a query. It
     * matches if the property's value is contained in the multivalued operand.
     *
     * @param string $propertyName The name of the property to compare against
     * @param iterable<mixed> $operand The value to compare with, multivalued
     * @return object
     * @throws InvalidQueryException if the operand is not iterable
     * @api
     */
    public function in(string $propertyName, $operand)
    {
        /** @phpstan-ignore function.alreadyNarrowedType (Annotations can be wrong) */
        if (!is_iterable($operand)) {
            throw new InvalidQueryException(sprintf('The "in" operator needs an array or Traversable as operand, %s given.', get_debug_type($operand)), 1795709659);
        }
        // Doctrine's Expr::in() quotes the operand elements as DQL literals; a non-iterable operand would be inserted as raw DQL.
        // Take care: In cannot be needled at the moment! DQL escapes it, but only as literals, making caching a bit harder.
        // This is a todo for Doctrine 2.1
        return $this->queryBuilder->expr()->in($this->getPropertyNameWithAlias($propertyName), $operand);
    }

    /**
     * Returns a less than criterion used for matching objects against a query
     *
     * @param string $propertyName The name of the property to compare against
     * @param mixed $operand The value to compare with
     * @return object
     * @api
     */
    public function lessThan(string $propertyName, $operand)
    {
        return $this->queryBuilder->expr()->lt($this->getPropertyNameWithAlias($propertyName), $this->getParamNeedle($operand));
    }

    /**
     * Returns a less or equal than criterion used for matching objects against a query
     *
     * @param string $propertyName The name of the property to compare against
     * @param mixed $operand The value to compare with
     * @return object
     * @api
     */
    public function lessThanOrEqual(string $propertyName, $operand)
    {
        return $this->queryBuilder->expr()->lte($this->getPropertyNameWithAlias($propertyName), $this->getParamNeedle($operand));
    }

    /**
     * Returns a greater than criterion used for matching objects against a query
     *
     * @param string $propertyName The name of the property to compare against
     * @param mixed $operand The value to compare with
     * @return object
     * @api
     */
    public function greaterThan(string $propertyName, $operand)
    {
        return $this->queryBuilder->expr()->gt($this->getPropertyNameWithAlias($propertyName), $this->getParamNeedle($operand));
    }

    /**
     * Returns a greater than or equal criterion used for matching objects against a query
     *
     * @param string $propertyName The name of the property to compare against
     * @param mixed $operand The value to compare with
     * @return object
     * @api
     */
    public function greaterThanOrEqual(string $propertyName, $operand)
    {
        return $this->queryBuilder->expr()->gte($this->getPropertyNameWithAlias($propertyName), $this->getParamNeedle($operand));
    }

    /**
     * Add parameters to the query
     *
     * @param array<mixed> $parameters
     * @return void
     */
    public function addParameters($parameters)
    {
        foreach ($parameters as $parameter) {
            $index = $this->parameterIndex++;
            $this->queryBuilder->setParameter($index, $parameter);
        }
    }

    /**
     * Gets all defined query parameters for the query being constructed.
     *
     * @return ArrayCollection<int,Parameter>
     */
    public function getParameters()
    {
        return $this->queryBuilder->getParameters();
    }

    /**
     * Get a needle for parameter binding.
     *
     * @param mixed $operand
     * @return string
     */
    protected function getParamNeedle($operand)
    {
        $index = $this->parameterIndex++;
        $this->queryBuilder->setParameter($index, $operand);
        return '?' . $index;
    }

    /**
     * Adds left join clauses along the given property path to the query, if needed.
     * This enables us to set conditions on related objects.
     *
     * @param string $propertyPath The path to a sub property, e.g. property.subProperty.foo, or a simple property name
     * @return string The last part of the property name prefixed by the used join alias, if joins have been added
     */
    protected function getPropertyNameWithAlias($propertyPath)
    {
        $aliases = $this->queryBuilder->getRootAliases();
        $previousJoinAlias = $aliases[0];
        if (strpos($propertyPath, '.') === false
            || $this->entityManager->getClassMetadata($this->entityClassName)->hasField($propertyPath)
        ) {
            return $previousJoinAlias . '.' . $propertyPath;
        }

        $propertyPathParts = explode('.', $propertyPath);
        $conditionPartsCount = count($propertyPathParts);
        for ($i = 0; $i < $conditionPartsCount - 1; $i++) {
            $joinProperty = $previousJoinAlias . '.' . $propertyPathParts[$i];
            $joinAlias = array_search($joinProperty, (array)$this->joins);
            if ($joinAlias === false) {
                $joinAlias = $propertyPathParts[$i] . $this->joinAliasCounter++;
                $this->queryBuilder->leftJoin($joinProperty, $joinAlias);
                $this->joins[$joinAlias] = $joinProperty;
            }
            $previousJoinAlias = $joinAlias;
        }

        return $previousJoinAlias . '.' . $propertyPathParts[$i];
    }

    /**
     * Return the SQL statements representing this Query.
     *
     * @return string|string[]
     */
    public function getSql()
    {
        return $this->queryBuilder->getQuery()->getSQL();
    }

    /**
     * We need to drop the query builder, as it contains a PDO instance deep inside.
     *
     * @return array
     */
    public function __sleep()
    {
        $this->parameters = $this->queryBuilder->getParameters();
        return ['entityClassName', 'constraint', 'orderings', 'parameterIndex', 'limit', 'offset', 'distinct', 'parameters', 'joins'];
    }

    /**
     * Recreate query builder and set state again.
     *
     * @return void
     */
    public function __wakeup()
    {
        if ($this->constraint !== null) {
            $this->queryBuilder->where($this->constraint);
        }

        if ($this->orderings !== []) {
            $aliases = $this->queryBuilder->getRootAliases();
            foreach ($this->orderings as $propertyName => $order) {
                $this->queryBuilder->addOrderBy($aliases[0] . '.' . $propertyName, $order);
            }
        }
        if (is_array($this->joins)) {
            foreach ($this->joins as $joinAlias => $join) {
                $this->queryBuilder->leftJoin($join, $joinAlias);
            }
        }
        $this->queryBuilder->setFirstResult($this->offset);
        $this->queryBuilder->setMaxResults($this->limit);
        $this->queryBuilder->distinct($this->distinct);
        $this->queryBuilder->setParameters($this->parameters);
        $this->parameters = new ArrayCollection();
    }

    /**
     * Cloning the query clones also the internal QueryBuilder,
     * as they are tightly coupled.
     */
    public function __clone()
    {
        $this->queryBuilder = clone $this->queryBuilder;
    }

    /**
     * @return QueryBuilder
     */
    public function getQueryBuilder()
    {
        return $this->queryBuilder;
    }
}
