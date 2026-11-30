<?php
namespace Neos\Flow\Tests\Unit\ResourceManagement;

/*
 * This file is part of the Neos.Flow package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use GuzzleHttp\Psr7\Utils;
use Neos\Error\Messages as FlowError;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Property\Exception\InvalidPropertyMappingConfigurationException;
use Neos\Flow\Property\PropertyMappingConfigurationInterface;
use Neos\Flow\ResourceManagement\CollectionInterface;
use Neos\Flow\ResourceManagement\Exception;
use Neos\Flow\ResourceManagement\PersistentResource;
use Neos\Flow\ResourceManagement\ResourceManager;
use Neos\Flow\ResourceManagement\ResourceTypeConverter;
use Neos\Flow\Tests\UnitTestCase;
use Neos\Http\Factories\FlowUploadedFile;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Log\LoggerInterface;

/**
 * Test case for the ResourceTypeConverter class
 */
class ResourceTypeConverterTest extends UnitTestCase
{
    /**
     * @var ResourceTypeConverter
     */
    protected $resourceTypeConverter;

    /**
     * @var PersistenceManagerInterface
     */
    protected $mockPersistenceManager;

    /**
     * @var ResourceManager
     */
    protected $mockResourceManager;

    protected function setUp(): void
    {
        $this->resourceTypeConverter = $this->getAccessibleMock(ResourceTypeConverter::class, ['dummy']);

        $this->mockPersistenceManager = $this->getMockBuilder(PersistenceManagerInterface::class)->getMock();
        $this->resourceTypeConverter->_set('persistenceManager', $this->mockPersistenceManager);

        $this->mockResourceManager = $this->getMockBuilder(ResourceManager::class)->getMock();
        $this->resourceTypeConverter->_set('resourceManager', $this->mockResourceManager);

        $mockCollection = $this->getMockBuilder(CollectionInterface::class)->getMock();
        $this->mockResourceManager->method('getCollection')->willReturnCallback(static function ($collectionName) use ($mockCollection) {
            return in_array($collectionName, [ResourceManager::DEFAULT_PERSISTENT_COLLECTION_NAME, 'configured', 'fromSource'], true) ? $mockCollection : null;
        });
    }

    /**
     * @test
     */
    public function checkMetadata()
    {
        self::assertEquals(['string', 'array', UploadedFileInterface::class], $this->resourceTypeConverter->getSupportedSourceTypes(), 'Source types do not match');
        self::assertEquals(PersistentResource::class, $this->resourceTypeConverter->getSupportedTargetType(), 'Target type does not match');
        self::assertEquals(1, $this->resourceTypeConverter->getPriority(), 'Priority does not match');
    }

    /**
     * @test
     */
    public function canConvertFromReturnsTrueIfSourceTypeIsAnArrayWithErrorSet()
    {
        self::assertTrue($this->resourceTypeConverter->canConvertFrom(['error' => \UPLOAD_ERR_OK], PersistentResource::class));
    }

    /**
     * @test
     */
    public function canConvertFromReturnsTrueIfSourceTypeIsAnArrayWithOriginallySubmittedResourceSet()
    {
        self::assertTrue($this->resourceTypeConverter->canConvertFrom(['originallySubmittedResource' => 'SomeResource'], PersistentResource::class));
    }

    /**
     * @test
     */
    public function convertFromReturnsNullIfSourceArrayIsEmpty()
    {
        self::assertNull($this->resourceTypeConverter->convertFrom([], PersistentResource::class));
    }

    /**
     * @test
     */
    public function convertFromReturnsNullIfNoFileWasUploaded()
    {
        $source = ['error' => \UPLOAD_ERR_NO_FILE];
        self::assertNull($this->resourceTypeConverter->convertFrom($source, PersistentResource::class));
    }

    /**
     * @test
     */
    public function convertFromReturnsTrueIfSourceIsAnArrayWithDataAndFilename()
    {
        $source = [
            'data' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/PchI7wAAAABJRU5ErkJggg==',
            'filename' => 'test.png'
        ];

        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->will(self::returnValue(new PersistentResource()));

        $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
    }

    /**
     * @test
     */
    public function convertFromReturnsNullIfNoFileWasUploadedAndEmptyHashIsSet()
    {
        $source = ['error' => \UPLOAD_ERR_NO_FILE, 'hash' => ''];
        self::assertNull($this->resourceTypeConverter->convertFrom($source, PersistentResource::class));
    }

    /**
     * @test
     */
    public function convertFromNeverImportsResourcesWithInvalidHash()
    {
        $source = [
            'filename' => 'test.txt',
            'collectionName' => 'persistent',
            'hash' => 'ce2ca76b0b4b82d6f88cca2466938c33b71144a5/some/path'
        ];

        $this->mockResourceManager->expects(self::never())->method('importResource');
        $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
    }

    /**
     * @test
     */
    public function convertFromReturnsPreviouslyUploadedResourceIfNoNewFileWasUploaded()
    {
        $source = [
            'error' => \UPLOAD_ERR_NO_FILE,
            'originallySubmittedResource' => [
                '__identity' => '79ecda60-1a27-69ca-17bf-a5d9e80e6c39'
            ]
        ];

        $expectedResource = new PersistentResource();
        $this->inject($this->resourceTypeConverter, 'persistenceManager', $this->mockPersistenceManager);
        $this->mockPersistenceManager->expects(self::once())->method('getObjectByIdentifier')->with('79ecda60-1a27-69ca-17bf-a5d9e80e6c39', PersistentResource::class)->will(self::returnValue($expectedResource));

        $actualResource = $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);

        self::assertInstanceOf(PersistentResource::class, $actualResource);
        self::assertSame($expectedResource, $actualResource);
    }

    /**
     * @test
     */
    public function convertFromReturnsNullIfSpecifiedResourceCantBeFound()
    {
        $source = [
            'error' => \UPLOAD_ERR_NO_FILE,
            'originallySubmittedResource' => [
                '__identity' => '79ecda60-1a27-69ca-17bf-a5d9e80e6c39'
            ]
        ];

        $this->inject($this->resourceTypeConverter, 'persistenceManager', $this->mockPersistenceManager);
        $this->mockPersistenceManager->expects(self::once())->method('getObjectByIdentifier')->with('79ecda60-1a27-69ca-17bf-a5d9e80e6c39', PersistentResource::class)->will(self::returnValue(null));

        $actualResource = $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);

        self::assertNull($actualResource);
    }

    /**
     * @test
     */
    public function convertFromReturnsAnErrorIfFileUploadFailed()
    {
        $source = [
            'error' => \UPLOAD_ERR_PARTIAL
        ];

        $actualResult = $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
        self::assertInstanceOf(FlowError\Error::class, $actualResult);
    }

    /**
     * @test
     */
    public function convertFromAddsSystemLogEntryIfFileUploadFailedDueToAServerError()
    {
        $source = [
            'error' => \UPLOAD_ERR_CANT_WRITE
        ];

        $mockSystemLogger = $this->getMockBuilder(LoggerInterface::class)->getMock();
        $mockSystemLogger->expects(self::once())->method('error');
        $this->inject($this->resourceTypeConverter, 'logger', $mockSystemLogger);

        $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
    }

    /**
     * @test
     */
    public function convertFromImportsResourceIfFileUploadSucceeded()
    {
        $source = [
            'tmp_name' => 'SomeFilename',
            'error' => \UPLOAD_ERR_OK
        ];
        $mockResource = $this->getMockBuilder(PersistentResource::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importUploadedResource')->with($source)->will(self::returnValue($mockResource));

        $actualResult = $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
        self::assertSame($mockResource, $actualResult);
    }

    /**
     * @test
     */
    public function convertFromReturnsAnErrorIfTheUploadedFileCantBeImported()
    {
        $this->inject($this->resourceTypeConverter, 'logger', $this->createMock(LoggerInterface::class));

        $source = [
            'tmp_name' => 'SomeFilename',
            'error' => \UPLOAD_ERR_OK
        ];
        $this->mockResourceManager->expects(self::once())->method('importUploadedResource')->with($source)->will(self::throwException(new Exception()));

        $actualResult = $this->resourceTypeConverter->convertFrom($source, PersistentResource::class);
        self::assertInstanceOf(FlowError\Error::class, $actualResult);
    }

    /**
     * @test
     */
    public function convertFromUsesDefaultCollectionIfNoConfigurationIsGiven()
    {
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', ResourceManager::DEFAULT_PERSISTENT_COLLECTION_NAME)->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'fromSource'], PersistentResource::class);
    }

    /**
     * @test
     */
    public function convertFromThrowsExceptionIfCollectionNameKeyInSourceDoesNotMatchConfiguredCollection()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
        ]);
        $this->mockResourceManager->expects(self::never())->method('importResourceFromContent');

        $this->expectException(InvalidPropertyMappingConfigurationException::class);
        $this->expectExceptionCode(1794922042);

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', 'collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromUsesCollectionNameKeyFromSourceIfNoCollectionIsConfigured()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', 'fromSource')->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', 'collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromUsesCollectionNameFromSourceIfNoCollectionIsConfigured()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', 'fromSource')->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromIgnoresEmptyCollectionNameFromSource()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', ResourceManager::DEFAULT_PERSISTENT_COLLECTION_NAME)->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => ''], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromUsesConfiguredCollectionIfNoCollectionNameIsSpecifiedInSource()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
        ]);
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', 'configured')->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromThrowsExceptionIfCollectionNameFromSourceDoesNotMatchConfiguredCollectionAndOverrideIsNotAllowed()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
        ]);
        $this->mockResourceManager->expects(self::never())->method('importResourceFromContent');

        $this->expectException(InvalidPropertyMappingConfigurationException::class);
        $this->expectExceptionCode(1794922042);

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromAcceptsCollectionNameFromSourceIfItMatchesConfiguredCollection()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
        ]);
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', 'configured')->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'configured'], PersistentResource::class, [], $mockConfiguration);
    }

    public static function nonTrueAllowCollectionOverrideValues(): array
    {
        return [
            'false' => [false],
            'string "true"' => ['true'],
            'int 1' => [1],
        ];
    }

    /**
     * @test
     * @dataProvider nonTrueAllowCollectionOverrideValues
     */
    public function convertFromThrowsExceptionIfCollectionNameFromSourceDoesNotMatchConfiguredCollectionAndAllowCollectionOverrideIsNotStrictlyTrue($allowCollectionOverride)
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_ALLOW_COLLECTION_OVERRIDE, $allowCollectionOverride],
        ]);
        $this->mockResourceManager->expects(self::never())->method('importResourceFromContent');

        $this->expectException(InvalidPropertyMappingConfigurationException::class);
        $this->expectExceptionCode(1794922042);

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromUsesCollectionNameFromSourceIfCollectionIsConfiguredAndOverrideIsAllowed()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_ALLOW_COLLECTION_OVERRIDE, true],
        ]);
        $this->mockResourceManager->expects(self::once())->method('importResourceFromContent')->with('content', 'test.png', 'fromSource')->willReturn(new PersistentResource());

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'fromSource'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromThrowsExceptionIfCollectionFromSourceDoesNotExist()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $this->mockResourceManager->expects(self::never())->method('importResourceFromContent');

        $this->expectException(InvalidPropertyMappingConfigurationException::class);
        $this->expectExceptionCode(1416687475);

        $this->resourceTypeConverter->convertFrom(['data' => base64_encode('content'), 'filename' => 'test.png', '__collectionName' => 'nonExisting'], PersistentResource::class, [], $mockConfiguration);
    }

    /**
     * @test
     */
    public function convertFromUsesCollectionNameFromUploadedFileIfNoCollectionIsConfigured()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $uploadedFile = new FlowUploadedFile(Utils::streamFor('content'), 7, \UPLOAD_ERR_OK, 'test.png', 'image/png');
        $uploadedFile->setCollectionName('fromSource');

        $mockResource = $this->getMockBuilder(PersistentResource::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importResource')->with(self::anything(), 'fromSource')->willReturn($mockResource);

        self::assertSame($mockResource, $this->resourceTypeConverter->convertFrom($uploadedFile, PersistentResource::class, [], $mockConfiguration));
    }

    /**
     * @test
     */
    public function convertFromReturnsErrorIfCollectionNameFromUploadedFileDoesNotMatchConfiguredCollectionAndOverrideIsNotAllowed()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
        ]);
        $uploadedFile = new FlowUploadedFile(Utils::streamFor('content'), 7, \UPLOAD_ERR_OK, 'test.png', 'image/png');
        $uploadedFile->setCollectionName('fromSource');

        $this->mockResourceManager->expects(self::never())->method('importResource');
        $mockLogger = $this->getMockBuilder(LoggerInterface::class)->getMock();
        $mockLogger->expects(self::once())->method('warning')->with(self::anything(), self::callback(static fn (array $context) => $context['exception'] instanceof InvalidPropertyMappingConfigurationException && $context['exception']->getCode() === 1794922042));
        $this->inject($this->resourceTypeConverter, 'logger', $mockLogger);

        self::assertInstanceOf(FlowError\Error::class, $this->resourceTypeConverter->convertFrom($uploadedFile, PersistentResource::class, [], $mockConfiguration));
    }

    /**
     * @test
     */
    public function convertFromUsesCollectionNameFromUploadedFileIfCollectionIsConfiguredAndOverrideIsAllowed()
    {
        $mockConfiguration = $this->getMockBuilder(PropertyMappingConfigurationInterface::class)->getMock();
        $mockConfiguration->method('getConfigurationValue')->willReturnMap([
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_COLLECTION_NAME, 'configured'],
            [ResourceTypeConverter::class, ResourceTypeConverter::CONFIGURATION_ALLOW_COLLECTION_OVERRIDE, true],
        ]);
        $uploadedFile = new FlowUploadedFile(Utils::streamFor('content'), 7, \UPLOAD_ERR_OK, 'test.png', 'image/png');
        $uploadedFile->setCollectionName('fromSource');

        $mockResource = $this->getMockBuilder(PersistentResource::class)->getMock();
        $this->mockResourceManager->expects(self::once())->method('importResource')->with(self::anything(), 'fromSource')->willReturn($mockResource);

        self::assertSame($mockResource, $this->resourceTypeConverter->convertFrom($uploadedFile, PersistentResource::class, [], $mockConfiguration));
    }
}
