<?php

namespace Tests\Unit;

use App\Enums\PermissionKey;
use App\Filament\Support\PermissionGroups;
use PHPUnit\Framework\TestCase;
use UnhandledMatchError;

class PermissionGroupsTest extends TestCase
{
    public function test_every_permission_has_a_label_description_and_exactly_one_profile_category(): void
    {
        $catalog = PermissionKey::cases();
        $groups = PermissionGroups::forOptions(array_column($catalog, 'value', 'value'));
        $categories = [];
        foreach ($groups as $category => $group) {
            foreach ($group['keys'] as $key) {
                $categories[$key][] = $category;
            }
        }

        $issues = [];
        foreach ($catalog as $permission) {
            $key = $permission->value;
            try {
                $label = trim($permission->label());
            } catch (UnhandledMatchError) {
                $label = '';
            }
            if ($label === '' || $label === $key) {
                $issues[] = "Defina um rótulo amigável para “{$key}” em PermissionKey::label().";
            }
            try {
                $description = trim($permission->description());
            } catch (UnhandledMatchError) {
                $description = '';
            }
            if ($description === '') {
                $issues[] = "Descreva a permissão “{$key}” em PermissionKey::description().";
            }

            $name = $label === '' ? $key : "“{$label}” ({$key})";
            $assigned = $categories[$key] ?? [];
            if ($assigned === []) {
                $issues[] = "A permissão {$name} está sem categoria em Equipe e permissões → Perfis. Associe a chave em PermissionGroups.php.";
            } elseif (count($assigned) > 1) {
                $issues[] = "A permissão {$name} aparece mais de uma vez em ".implode(', ', $assigned).'. Mantenha uma única ocorrência em PermissionGroups.php.';
            }
        }

        self::assertEmpty($issues, implode("\n", $issues));
    }
}
