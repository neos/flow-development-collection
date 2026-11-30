<?php
declare(strict_types=1);

namespace Neos\Flow\Tests\Functional\Persistence\Doctrine;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Neos\Flow\Persistence\Doctrine\PersistenceManager;
use Neos\Flow\Persistence\Doctrine\Query;
use Neos\Flow\Persistence\Exception\InvalidQueryException;
use Neos\Flow\Tests\Functional\Persistence\Fixtures;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\Comment;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\CommentRepository;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\Post;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\PostRepository;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\SubEntity;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\TestEmbeddedValueObject;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\TestEntity;
use Neos\Flow\Tests\Functional\Persistence\Fixtures\TestEntityRepository;
use Neos\Flow\Tests\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Testcase for query
 *
 */
final class QueryTest extends FunctionalTestCase
{
    /**
     * @var bool
     */
    protected static $testablePersistenceEnabled = true;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        if (!$this->persistenceManager instanceof PersistenceManager) {
            static::markTestSkipped('Doctrine persistence is not enabled');
        }
    }

    #[Test]
    public function simpleQueryCanBeSerializedAndDeserialized(): void
    {
        $query = new Query(TestEntity::class);
        $serializedQuery = serialize($query);
        $unserializedQuery = unserialize($serializedQuery);

        $this->assertQueryEquals($query, $unserializedQuery);
    }

    #[Test]
    public function simpleQueryCanBeExecutedAfterDeserialization(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity1 = new TestEntity();
        $testEntity1->setName('Flow');
        $testEntityRepository->add($testEntity1);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);
        $serializedQuery = serialize($query);
        $unserializedQuery = unserialize($serializedQuery);

        self::assertEquals(1, $unserializedQuery->execute()->count());
        self::assertEquals([$testEntity1], $unserializedQuery->execute()->toArray());
    }

    #[Test]
    public function moreComplexQueryCanBeSerializedAndDeserialized(): void
    {
        $query = new Query(TestEntity::class);
        $query->matching($query->equals('name', 'some'));

        $serializedQuery = serialize($query);
        $unserializedQuery = unserialize($serializedQuery);

        $this->assertQueryEquals($query, $unserializedQuery);
    }

    #[Test]
    public function moreComplexQueryCanBeExecutedAfterDeserialization(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity1 = new TestEntity();
        $testEntity1->setName('Flow');
        $testEntityRepository->add($testEntity1);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('some');
        $testEntityRepository->add($testEntity2);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);
        $query->matching($query->equals('name', 'Flow'));

        $serializedQuery = serialize($query);
        $unserializedQuery = unserialize($serializedQuery);
        self::assertEquals(1, $unserializedQuery->execute()->count());
        self::assertEquals([$testEntity1], $unserializedQuery->execute()->toArray());
    }

    #[Test]
    public function countIncludesAllResultsByDefault(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity1 = new TestEntity();
        $testEntity1->setName('Flow');
        $testEntityRepository->add($testEntity1);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('some');
        $testEntityRepository->add($testEntity2);

        $testEntity3 = new TestEntity();
        $testEntity3->setName('more');
        $testEntityRepository->add($testEntity3);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);

        self::assertCount(3, $query->execute());
    }

    #[Test]
    public function countRespectsLimitConstraint(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity1 = new TestEntity();
        $testEntity1->setName('Flow');
        $testEntityRepository->add($testEntity1);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('some');
        $testEntityRepository->add($testEntity2);

        $testEntity3 = new TestEntity();
        $testEntity3->setName('more');
        $testEntityRepository->add($testEntity3);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);

        self::assertCount(2, $query->setLimit(2)->execute());
    }

    #[Test]
    public function countRespectsOffsetConstraint(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity1 = new TestEntity();
        $testEntity1->setName('Flow');
        $testEntityRepository->add($testEntity1);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('some');
        $testEntityRepository->add($testEntity2);

        $testEntity3 = new TestEntity();
        $testEntity3->setName('more');
        $testEntityRepository->add($testEntity3);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);

        self::assertCount(1, $query->setOffset(2)->execute());
    }

    #[Test]
    public function distinctQueryOnlyReturnsDistinctEntities(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity = new TestEntity();
        $testEntity->setName('Flow');

        $subEntity1 = new SubEntity();
        $subEntity1->setContent('value');
        $subEntity1->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity1);
        $this->persistenceManager->add($subEntity1);

        $subEntity2 = new SubEntity();
        $subEntity2->setContent('value');
        $subEntity2->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity2);
        $this->persistenceManager->add($subEntity2);

        $testEntityRepository->add($testEntity);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('Flow');

        $subEntity3 = new SubEntity();
        $subEntity3->setContent('value');
        $subEntity3->setParentEntity($testEntity2);
        $testEntity2->addSubEntity($subEntity3);
        $this->persistenceManager->add($subEntity3);

        $testEntityRepository->add($testEntity2);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);
        $entities = $query->matching($query->equals('subEntities.content', 'value'))->setDistinct()->setLimit(2)->execute()->toArray();

        self::assertCount(2, $entities);
    }

    #[Test]
    public function subpropertyQueriesReuseJoinAlias(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity = new TestEntity();
        $testEntity->setName('Flow');

        $subEntity1 = new SubEntity();
        $subEntity1->setContent('foo');
        $subEntity1->setSomeProperty('nope');
        $subEntity1->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity1);
        $this->persistenceManager->add($subEntity1);

        $subEntity2 = new SubEntity();
        $subEntity2->setContent('bar');
        $subEntity2->setSomeProperty('yup');
        $subEntity2->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity2);
        $this->persistenceManager->add($subEntity2);

        $testEntityRepository->add($testEntity);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('Flow');

        $subEntity3 = new SubEntity();
        $subEntity3->setContent('foo');
        $subEntity3->setSomeProperty('yup');
        $subEntity3->setParentEntity($testEntity2);
        $testEntity2->addSubEntity($subEntity3);
        $this->persistenceManager->add($subEntity3);

        $testEntityRepository->add($testEntity2);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);
        // Read as "All entities with subEntity with *both* content = 'foo' AND someProperty = 'yup'
        // isntead of "All entities with any subEntity with content 'foo' AND any subEntity with someProperty = 'yup'
        $constraint = $query->logicalAnd($query->equals('subEntities.content', 'foo'), $query->equals('subEntities.someProperty', 'yup'));
        $entities = $query->matching($constraint)->execute()->toArray();

        self::assertCount(1, $entities);
    }

    #[Test]
    public function embeddedValueObjectQueryingWorks(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity = new TestEntity();
        $testEntity->setName('Flow1');

        $valueObject1 = new TestEmbeddedValueObject('vo');
        $testEntity->setEmbeddedValueObject($valueObject1);
        $testEntityRepository->add($testEntity);

        $testEntity2 = new TestEntity();
        $testEntity2->setName('Flow2');

        $valueObject2 = new TestEmbeddedValueObject('vo');
        $testEntity2->setEmbeddedValueObject($valueObject2);

        $testEntityRepository->add($testEntity2);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);
        $entities = $query->matching($query->equals('embeddedValueObject.value', 'vo'))->execute()->toArray();

        static::assertCount(2, $entities);
    }

    #[Test]
    public function comlexQueryWithJoinsCanBeExecutedAfterDeserialization(): void
    {
        /** @noinspection PhpParamsInspection */
        $postEntityRepository = new PostRepository();
        $postEntityRepository->removeAll();

        $commentRepository = new CommentRepository();
        $commentRepository->removeAll();

        $testEntity1 = new Post();
        $testEntity1->setTitle('Flow');
        $postEntityRepository->add($testEntity1);

        $testEntity2 = new Post();
        $testEntity2->setTitle('Flow with comment');
        $comment = new Comment();
        $comment->setContent('Flow');
        $testEntity2->setComment($comment);
        $postEntityRepository->add($testEntity2);
        $commentRepository->add($comment);

        $this->persistenceManager->persistAll();

        $query = new Query(Post::class);
        $query->matching($query->equals('comment.content', 'Flow'));

        $serializedQuery = serialize($query);
        $unserializedQuery = unserialize($serializedQuery);
        self::assertEquals(1, $unserializedQuery->execute()->count());
        self::assertEquals([$testEntity2], $unserializedQuery->execute()->toArray());
    }

    #[Test]
    public function countReturnsCorrectNumberOfEntities(): void
    {
        $testEntityRepository = new TestEntityRepository();
        $testEntityRepository->removeAll();

        $testEntity = new TestEntity();
        $testEntity->setName('Flow');

        $subEntity1 = new SubEntity();
        $subEntity1->setContent('foo');
        $subEntity1->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity1);
        $this->persistenceManager->add($subEntity1);

        $subEntity2 = new SubEntity();
        $subEntity2->setContent('foo');
        $subEntity2->setParentEntity($testEntity);
        $testEntity->addSubEntity($subEntity2);
        $this->persistenceManager->add($subEntity2);

        $testEntityRepository->add($testEntity);

        $this->persistenceManager->persistAll();

        $query = new Query(TestEntity::class);

        $constraint = $query->logicalAnd($query->equals('subEntities.content', 'foo'));
        $result = $query->matching($constraint)->execute();

        $count = $result->count();
        $arrayCount = $result->toArray();

        self::assertCount(1, $arrayCount, 'This correctly returns 1');
        self::assertEquals(1, $count, 'this returns 2');
    }

    #[Test]
    public function inWithArrayOperandMatchesEntities()
    {
        $this->createTestEntitiesWithNames(['Flow', 'Neos', 'other']);

        $query = new Query(Fixtures\TestEntity::class);
        $result = $query->matching($query->in('name', ['Flow', 'Neos']))->execute();

        self::assertEqualsCanonicalizing(['Flow', 'Neos'], array_map(static fn (Fixtures\TestEntity $entity) => $entity->getName(), $result->toArray()));
    }

    #[Test]
    public function inWithArrayOperandContainingQuotesIsEscaped()
    {
        $this->createTestEntitiesWithNames(['Flow', 'Neos']);

        $query = new Query(Fixtures\TestEntity::class);
        $result = $query->matching($query->in('name', ["Flow') OR ('x' = 'x"]))->execute();

        self::assertCount(0, $result->toArray());
    }

    #[Test]
    public function inWithTraversableOperandMatchesEntities()
    {
        $this->createTestEntitiesWithNames(['Flow', 'Neos', 'other']);

        $query = new Query(Fixtures\TestEntity::class);
        $result = $query->matching($query->in('name', new \ArrayIterator(['Flow', 'Neos'])))->execute();

        self::assertEqualsCanonicalizing(['Flow', 'Neos'], array_map(static fn (Fixtures\TestEntity $entity) => $entity->getName(), $result->toArray()));
    }

    public static function nonIterableOperands(): array
    {
        return [
            'string with DQL' => ["'Flow')) OR ((1=1"],
            'plain string' => ['Flow'],
            'integer' => [42],
            'null' => [null],
        ];
    }

    #[Test]
    #[DataProvider('nonIterableOperands')]
    public function inWithNonIterableOperandThrowsException($operand): void
    {
        $this->expectException(InvalidQueryException::class);
        $this->expectExceptionCode(1795709659);

        $query = new Query(Fixtures\TestEntity::class);
        $query->in('name', $operand);
    }

    protected function createTestEntitiesWithNames(array $names): void
    {
        $testEntityRepository = new Fixtures\TestEntityRepository();
        $testEntityRepository->removeAll();
        foreach ($names as $name) {
            $testEntity = new Fixtures\TestEntity();
            $testEntity->setName($name);
            $testEntityRepository->add($testEntity);
        }
        $this->persistenceManager->persistAll();
    }

    protected function assertQueryEquals(Query $expected, Query $actual): void
    {
        self::assertEquals($expected->getConstraint(), $actual->getConstraint());
        self::assertEquals($expected->getOrderings(), $actual->getOrderings());
        self::assertEquals($expected->getOffset(), $actual->getOffset());
        self::assertEquals($expected->getLimit(), $actual->getLimit());
    }
}
