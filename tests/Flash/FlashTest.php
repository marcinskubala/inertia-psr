<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Flash;

use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\TestCase;

use const PHP_INT_MAX;

final class FlashTest extends TestCase
{
    public function test_get_flashed_returns_empty_array_when_storage_returns_null(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn(null);

        $flash = new Flash($flashStorage);

        $this->assertSame([], $flash->getFlashed());
    }

    public function test_get_flashed_returns_existing_flash_data(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([
                'success' => 'Saved successfully',
                'warning' => 'Check your input',
            ]);

        $flash = new Flash($flashStorage);

        $this->assertSame(
            [
                'success' => 'Saved successfully',
                'warning' => 'Check your input',
            ],
            $flash->getFlashed(),
        );
    }

    public function test_pull_flashed_retrieves_and_removes_existing_flash_data(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage->expects($this->never())->method('rememberPulled');
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn(['success' => 'Saved successfully']);

        $flash = new Flash($flashStorage);

        $this->assertSame(['success' => 'Saved successfully'], $flash->pullFlashed());
    }

    public function test_pull_flashed_returns_empty_array_when_storage_returns_null(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn(null);

        $flash = new Flash($flashStorage);

        $this->assertSame([], $flash->pullFlashed());
    }

    public function test_flash_sets_data_for_string_key(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                ['success' => 'Saved successfully'],
            );

        $flash = new Flash($flashStorage);

        $result = $flash->flash('success', 'Saved successfully');

        $this->assertSame($flash, $result);
    }

    public function test_flash_sets_data_for_array_payload(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                [
                    'success' => 'Saved successfully',
                    'warning' => 'Check your input',
                ],
            );

        $flash = new Flash($flashStorage);

        $flash->flash([
            'success' => 'Saved successfully',
            'warning' => 'Check your input',
        ]);
    }

    public function test_flash_sets_data_for_backed_enum_key(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                ['success-message' => 'Saved successfully'],
            );

        $flash = new Flash($flashStorage);

        $flash->flash(TestBackedFlashKey::Success, 'Saved successfully');
    }

    public function test_flash_sets_data_for_unit_enum_key(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                ['Warning' => 'Check your input'],
            );

        $flash = new Flash($flashStorage);

        $flash->flash(TestUnitFlashKey::Warning, 'Check your input');
    }

    public function test_flash_merges_existing_flash_data_with_new_values(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([
                'success' => 'Saved successfully',
            ]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                [
                    'success' => 'Saved successfully',
                    'warning' => 'Check your input',
                ],
            );

        $flash = new Flash($flashStorage);

        $flash->flash('warning', 'Check your input');
    }

    public function test_flash_overwrites_existing_value_when_same_key_is_flashed_again(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn([
                'success' => 'Old message',
            ]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(
                SessionKey::FlashData->value,
                [
                    'success' => 'New message',
                ],
            );

        $flash = new Flash($flashStorage);

        $flash->flash('success', 'New message');
    }

    public function test_forget_flashed_replaces_data_without_extending_expiration(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->expects($this->once())->method('get')->willReturn([
            'toast' => ['title' => 'Saved', 'message' => 'Details'],
            'success-message' => 'Saved',
            'Warning' => 'Check input',
            'literal.key' => 'literal',
            'literal' => ['key' => 'nested'],
            'scalar' => 'value',
            'keep' => 'keep',
        ]);
        $storage->expects($this->never())->method('set');
        $storage->expects($this->once())->method('replace')->with(SessionKey::FlashData->value, [
            'toast' => ['title' => 'Saved'],
            'literal' => ['key' => 'nested'],
            'scalar' => 'value',
            'keep' => 'keep',
        ]);

        $flash = new Flash($storage);

        $this->assertSame($flash, $flash->forgetFlashed([
            'toast.message',
            TestBackedFlashKey::Success,
            TestUnitFlashKey::Warning,
            'literal.key',
            'scalar.missing',
            'missing.path',
        ]));
    }

    public function test_forget_flashed_removes_last_key(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->method('get')->willReturn(['notice' => null]);
        $storage->expects($this->once())->method('replace')->with(SessionKey::FlashData->value, []);
        $storage->expects($this->never())->method('set');

        new Flash($storage)->forgetFlashed('notice');
    }

    public function test_forget_flashed_does_not_create_new_flash_data(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->method('get')->willReturn(null);
        $storage->expects($this->never())->method('replace');
        $storage->expects($this->never())->method('set');

        new Flash($storage)->forgetFlashed('missing');
    }

    public function test_pull_flashed_for_page_remembers_raw_data_in_the_adapter(): void
    {
        $data = ['notice' => 'Saved', 'id' => PHP_INT_MAX];
        $storage = $this->createMock(FlashInterface::class);
        $storage->expects($this->once())->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn($data);
        $storage->expects($this->once())->method('rememberPulled')
            ->with(SessionKey::FlashData->value, $data);

        $this->assertSame($data, new Flash($storage)->pullFlashedForPage());
    }

    public function test_pull_flashed_for_page_does_not_remember_empty_or_invalid_values(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->expects($this->exactly(3))->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturnOnConsecutiveCalls(null, [], 'invalid');
        $storage->expects($this->never())->method('rememberPulled');

        $flash = new Flash($storage);
        $this->assertSame([], $flash->pullFlashedForPage());
        $this->assertSame([], $flash->pullFlashedForPage());
        $this->assertSame([], $flash->pullFlashedForPage());
    }

    public function test_reflash_pulled_merges_newer_values_and_does_not_restore_explicit_pulls(): void
    {
        $key = SessionKey::FlashData->value;
        $storage = new ArrayFlash([$key => ['first' => 'old', 'second' => 'keep']]);
        $flash = new Flash($storage);
        $flash->pullFlashedForPage();

        $storage->set($key, ['first' => 'newer', 'third' => 'keep']);
        $flash->pullFlashedForPage();

        $storage->set($key, ['manual' => 'consumed explicitly']);
        $flash->pullFlashed();

        $storage->set($key, ['first' => 'newest', 'fourth' => 'keep']);

        // The adapter, not the core Flash instance, owns the remembered data.
        new Flash($storage)->reflashPulled();

        $this->assertSame([
            'first' => 'newest',
            'second' => 'keep',
            'third' => 'keep',
            'fourth' => 'keep',
        ], $flash->pullFlashed());

        // The remembered data was consumed during reflash and cannot be restored twice.
        $flash->reflashPulled();
        $this->assertSame([], $flash->getFlashed());
    }

    public function test_reflash_pulled_does_not_modify_the_session_when_nothing_was_remembered(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->expects($this->once())->method('pullRemembered')
            ->with(SessionKey::FlashData->value)
            ->willReturn([]);
        $storage->expects($this->never())->method('get');
        $storage->expects($this->never())->method('set');

        new Flash($storage)->reflashPulled();
    }

    public function test_resetting_the_adapter_discards_bookkeeping_without_touching_session_data(): void
    {
        $key = SessionKey::FlashData->value;
        $storage = new ArrayFlash([$key => ['previous' => 'consumed']]);
        $flash = new Flash($storage);
        $flash->pullFlashedForPage();
        $storage->set($key, ['current' => 'keep']);

        $storage->reset();
        $flash->reflashPulled();

        $this->assertSame(['current' => 'keep'], $flash->getFlashed());
    }
}

enum TestBackedFlashKey: string
{
    case Success = 'success-message';
}

enum TestUnitFlashKey
{
    case Warning;
}
