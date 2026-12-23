<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Tests;

use NexteraMatt\SupportDashboard\Cache\ApcuStore;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RequiresSetting;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('apcu')]
#[RequiresSetting('apc.enable_cli', '1')]
final class ApcuStoreTest extends TestCase
{
    public function testStoresAndDeletesUnderItsOwnPrefix(): void
    {
        self::assertTrue(ApcuStore::isAvailable());
        $prefix = bin2hex(random_bytes(6));
        $store = new ApcuStore("{$prefix}:a:");
        $other = new ApcuStore("{$prefix}:b:");

        self::assertNull($store->get('key'));
        $store->set('key', ['value' => ['x']], 60);
        self::assertSame(['value' => ['x']], $store->get('key'));
        self::assertNull($other->get('key'));

        $store->delete('key');
        self::assertNull($store->get('key'));
    }
}
