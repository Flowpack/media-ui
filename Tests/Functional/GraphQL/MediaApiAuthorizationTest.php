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
use Flowpack\Media\Ui\GraphQL\Types;
use Flowpack\Media\Ui\Tests\Functional\AbstractMediaTestCase;
use Neos\Flow\Security\Exception\AccessDeniedException;
use Neos\Flow\Security\Exception\NoTokensAuthenticatedException;

/**
 * The GraphQL endpoint is handled by a middleware before routing, so it is neither covered by the
 * firewall nor by the MVC policy. Every query and mutation of the API therefore has to be guarded
 * by a method privilege, see Configuration/Policy.yaml.
 */
class MediaApiAuthorizationTest extends AbstractMediaTestCase
{
    /**
     * @var boolean
     */
    protected static $testablePersistenceEnabled = true;

    /**
     * Without testable security the authorization checks are disabled completely, which would make
     * this test pointless.
     *
     * @var boolean
     */
    protected $testableSecurityEnabled = true;

    public function testAnonymousQueryIsDenied(): void
    {
        $mediaApi = $this->getObject(MediaApi::class);

        $this->assertAccessIsDenied(fn() => $mediaApi->assetCount(Types\AssetSourceId::default()));
    }

    public function testAnonymousMutationIsDenied(): void
    {
        $mediaApi = $this->getObject(MediaApi::class);

        $this->assertAccessIsDenied(fn() => $mediaApi->createTag(Types\TagLabel::fromString('Should never be created'), Types\AssetSourceId::default()));
    }

    public function testEditorCanUseTheApi(): void
    {
        $this->authenticateRoles(['Neos.Neos:Editor']);

        $mediaApi = $this->getObject(MediaApi::class);

        $this->assertIsInt($mediaApi->assetCount(Types\AssetSourceId::default()));
    }

    /**
     * Depending on the state of the authentication the access is denied either because no token
     * could be authenticated or because the privilege was not granted.
     */
    private function assertAccessIsDenied(callable $call): void
    {
        try {
            $call();
        } catch (NoTokensAuthenticatedException|AccessDeniedException $exception) {
            $this->addToAssertionCount(1);
            return;
        }

        $this->fail('The anonymous access to the Media API was not denied.');
    }
}
