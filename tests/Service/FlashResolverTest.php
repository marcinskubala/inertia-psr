<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\TestCase;

final class FlashResolverTest extends TestCase
{
    public function test_resolve_flash_data_returns_empty_array_when_no_flash_data_is_available(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage->expects($this->never())->method('rememberPulled');
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn(null);

        $resolver = new FlashResolver(new Flash($flashStorage));

        $this->assertSame([], $resolver->resolveFlashData());
    }

    public function test_resolve_flash_data_returns_empty_array_when_flash_data_is_not_an_array(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage->expects($this->never())->method('rememberPulled');
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn('invalid');

        $resolver = new FlashResolver(new Flash($flashStorage));

        $this->assertSame([], $resolver->resolveFlashData());
    }

    public function test_resolve_flash_data_returns_flash_key_when_flash_data_exists(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage->expects($this->once())->method('rememberPulled')
            ->with(SessionKey::FlashData->value, [
                'success' => 'Saved successfully',
                'warning' => 'Check your input',
            ]);
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn([
                'success' => 'Saved successfully',
                'warning' => 'Check your input',
            ]);

        $resolver = new FlashResolver(new Flash($flashStorage));

        $this->assertSame(
            [
                'flash' => [
                    'success' => 'Saved successfully',
                    'warning' => 'Check your input',
                ],
            ],
            $resolver->resolveFlashData(),
        );
    }
}
