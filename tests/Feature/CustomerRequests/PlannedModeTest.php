<?php

namespace Tests\Feature\CustomerRequests;

use App\Enums\ServiceExecutionMode;
use App\Services\PlannedMode;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PlannedModeTest extends TestCase
{
    public static function modes(): iterable
    {
        foreach (['field', 'laboratory', null] as $default) {
            foreach (['field', 'laboratory', null] as $override) {
                foreach (ServiceExecutionMode::cases() as $service) {
                    $expected = match ($service) {
                        ServiceExecutionMode::Both => $override ?? $default,
                        ServiceExecutionMode::Field => 'field',
                        ServiceExecutionMode::Laboratory => 'laboratory',
                    };
                    yield [$service, $default, $override, $expected];
                }
            }
        }
    }

    #[DataProvider('modes')]
    public function test_allowed_mode_precedence(ServiceExecutionMode $service, ?string $default, ?string $override, ?string $expected): void
    {
        self::assertSame($expected, PlannedMode::resolve($service, $default, $override));
    }

    public function test_disagreement_with_resolved_mode_requires_review(): void
    {
        $this->expectException(ValidationException::class);
        PlannedMode::line(ServiceExecutionMode::Both, 'laboratory', [
            'mode_override' => null, 'planned_mode' => 'field',
        ], 0);
    }

    public function test_legacy_line_without_metadata_keeps_its_mode(): void
    {
        self::assertSame('field', PlannedMode::line(ServiceExecutionMode::Both, null, ['planned_mode' => 'field'], 0)['planned_mode']);
    }
}
