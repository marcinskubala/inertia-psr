<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Flash;

use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\TestCase;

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
}

enum TestBackedFlashKey: string
{
    case Success = 'success-message';
}

enum TestUnitFlashKey
{
    case Warning;
}
