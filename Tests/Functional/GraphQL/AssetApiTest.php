<?php

declare(strict_types=1);

namespace Flowpack\Media\Ui\Tests\Functional\GraphQL;

/*
 * This file is part of the Flowpack.Media.Ui package.
 *
 * (c) Contributors of the Neos Project - www.neos.io
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use Flowpack\Media\Ui\GraphQL\MediaApi;
use Flowpack\Media\Ui\GraphQL\Resolver\Type\AssetResolver;
use Flowpack\Media\Ui\GraphQL\Types;
use Flowpack\Media\Ui\Tests\Functional\AbstractMediaTestCase;
use Flowpack\Media\Ui\Tests\Functional\TestAssetUsageStrategy;
use Neos\Flow\Persistence\Doctrine\PersistenceManager;
use Neos\Media\Domain\Model\AssetInterface;
use Neos\Media\Domain\Repository\AssetRepository;
use PHPUnit\Framework\Assert;

use function Wwwision\Types\instantiate;

/**
 * Testcase for the Media.Ui API
 */
class AssetApiTest extends AbstractMediaTestCase
{

    /**
     * @var boolean
     */
    protected static $testablePersistenceEnabled = true;

    protected MediaApi $mediaApi;
    protected AssetResolver $assetResolver;
    protected TestAssetUsageStrategy $testAssetUsageStrategy;
    protected AssetRepository $assetRepository;
    protected false $isolated;

    protected function setUp(): void
    {
        parent::setUp();
        $this->isolated = false;
        if (!$this->persistenceManager instanceof PersistenceManager) {
            static::markTestSkipped('Doctrine persistence is not enabled');
        }

        $this->mediaApi = $this->getObject(MediaApi::class);
        $this->assetResolver = $this->getObject(AssetResolver::class);
        $this->testAssetUsageStrategy = $this->getObject(TestAssetUsageStrategy::class);
        $this->assetRepository = $this->getObject(AssetRepository::class);

        // Reset the test strategy before each test
        $this->testAssetUsageStrategy->reset();

        $this->authenticateRoles(['Neos.Neos:Editor']);
    }

    public function testUploadFile(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFile($file, Types\AssetSourceId::default());

        $this->assertTrue($result->success);
        Assert::assertNotNull($result->filename);
        $this->assertEquals('test.svg', $result->filename->value);
    }

    public function testUploadFiles(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );

        $this->assertCount(1, $result->values);
        $uploadResult = $result->values['test.svg'] ?? null;
        $this->assertInstanceOf(Types\FileUploadResult::class, $uploadResult);
        $this->assertTrue($uploadResult->success);
        Assert::assertNotNull($uploadResult->filename);
        $this->assertEquals('test.svg', $uploadResult->filename->value);
    }

    public function testEditAsset(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);

        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $this->assertEquals($file->clientFilename, $asset->filename->value);

        // Edit the asset
        $editResult = $this->mediaApi->editAsset(
            $asset->id,
            $asset->assetSource->id,
            Types\Filename::fromString('new-name.svg'),
            instantiate(Types\AssetEditOptions::class, [
                'generateRedirects' => false,
            ])
        );

        $this->assertTrue($editResult->success);
        $editedAssets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($editedAssets);
        $editedAsset = $editedAssets->assets[0];
        $this->assertEquals('new-name.svg', $editedAsset->filename->value);
    }

    public function testDeleteUnusedAssetWorks(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $this->assertEquals($file->clientFilename, $asset->filename->value);

        // Delete the asset
        $deleteResult = $this->mediaApi->deleteAsset($asset->id, $asset->assetSource->id);
        $this->persistenceManager->persistAll();

        $this->assertTrue($deleteResult->success);
        $assetsAfterDeletion = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assetsAfterDeletion);
        $this->assertCount(0, $assetsAfterDeletion->assets);
    }

    public function testDeleteUsedAssetFails(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();
        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];

        // Get the actual asset entity from repository and mark it as used
        /** @var AssetInterface $assetEntity */
        $assetEntity = $this->assetRepository->findByIdentifier($asset->id->value);
        $this->assertInstanceOf(AssetInterface::class, $assetEntity);
        $this->testAssetUsageStrategy->markAssetAsUsed($assetEntity);

        // Try to delete the used asset
        $deleteResult = $this->mediaApi->deleteAsset($asset->id, $asset->assetSource->id);
        $this->persistenceManager->persistAll();

        $this->assertFalse($deleteResult->success);
        $assetsAfterDeletion = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assetsAfterDeletion);
        $this->assertCount(1, $assetsAfterDeletion->assets);
    }

    public function testUpdateAsset(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $this->assertEquals($file->clientFilename, $asset->filename->value);

        $updatedAsset = $this->mediaApi->updateAsset(
            $asset->id,
            $asset->assetSource->id,
            'some label',
            'some caption',
            'copyright notice',
        );
        Assert::assertNotNull($updatedAsset);

        $this->assertEquals($asset->id, $updatedAsset->id);
        $this->assertEquals('some label', $this->assetResolver->label($updatedAsset));
        $this->assertEquals('some caption', $this->assetResolver->caption($updatedAsset));
        $this->assertEquals('copyright notice', $this->assetResolver->copyrightNotice($updatedAsset));
    }

    public function testGetAsset(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $this->assertEquals($file->clientFilename, $asset->filename->value);

        $fetchedAsset = $this->mediaApi->asset(
            $asset->id,
            $asset->assetSource->id,
        );
        Assert::assertNotNull($fetchedAsset);
        $this->assertEquals($asset->id, $fetchedAsset->id);
    }

    public function testAssetCount(): void
    {
        $assetCount = $this->mediaApi->assetCount(Types\AssetSourceId::default());
        $this->assertEquals(0, $assetCount);

        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assetCount = $this->mediaApi->assetCount(Types\AssetSourceId::default());
        $this->assertEquals(1, $assetCount);

        $unusedAssetCount = $this->mediaApi->unusedAssetCount(Types\AssetSourceId::default());
        $this->assertEquals(1, $unusedAssetCount);
    }

    public function testAssetSources(): void
    {
        $assetSources = $this->mediaApi->assetSources();
        $this->assertGreaterThanOrEqual(1, count($assetSources->items));
        $assetSource = $assetSources->items['neos'] ?? null;
        $this->assertEquals('Neos', $assetSource?->label);
    }

    public function testConfig(): void
    {
        $config = $this->mediaApi->config();
        $this->assertEquals(Types\DateTime::now(), $config->currentServerTime);
        $this->assertGreaterThan(0, $config->uploadMaxFileSize->value);
        $this->assertGreaterThan(0, $config->uploadMaxFileUploadLimit);
        $this->assertTrue($config->canManageAssets);
        $this->assertTrue($config->canManageTags);
        $this->assertTrue($config->canManageAssetCollections);
//        $this->assertTrue($config->supportsMetadataEditing);
        $this->assertNull($config->defaultAssetCollectionId);
    }

    public function testAssetUsageDetails(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $usageDetails = $this->mediaApi->assetUsageDetails(
            $asset->id,
            $asset->assetSource->id,
        );
        $this->assertEmpty($usageDetails->groups);

        // TODO: Add a test for the usage details when the asset is used in a content repository
    }

    public function testAssetUsageCount(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $assets = $this->mediaApi->assets(Types\AssetSourceId::default());
        Assert::assertNotNull($assets);
        $asset = $assets->assets[0];
        $usageCount = $this->mediaApi->assetUsageCount(
            $asset->id,
            $asset->assetSource->id,
        );
        $this->assertEquals(0, $usageCount);

        // TODO: Add a test for the usage count when the asset is used in a content repository
    }

    /**
     * @group entity-usage
     */
    public function testUnusedAssets(): void
    {
        $file = self::createFile();
        $result = $this->mediaApi->uploadFiles(
            Types\UploadedFiles::fromArray([$file]),
            Types\AssetSourceId::default(),
        );
        $this->assertCount(1, $result->values);
        $this->persistenceManager->persistAll();

        $unusedAssets = $this->mediaApi->unusedAssets(Types\AssetSourceId::default());
        $unusedAsset = $unusedAssets->assets[0];
        $this->assertCount(1, $unusedAssets->assets);
        $this->assertEquals($file->clientFilename, $unusedAsset->filename->value);
    }
}
