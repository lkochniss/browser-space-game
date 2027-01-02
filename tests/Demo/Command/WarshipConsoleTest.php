<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Research\Service\ResearchTree;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Ship\WarshipYard;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-398: Alle Kampfschiffklassen in der Konsole, mit Grund vor der Wahl. */
final class WarshipConsoleTest extends ConsoleTestCase
{
    use WarshipYard;

    #[DataProvider('warships')]
    public function test_the_class_can_be_built_once_everything_is_there(ShipClass $class): void
    {
        $this->readyFor($this->home, $class);

        $output = $this->play(['Schiff bauen', $class->getLabel(), 'Beenden']);

        self::assertDoesNotMatchRegularExpression('/🔒 ' . preg_quote($class->getLabel(), '/') . ' \(/u', $output);
        self::assertStringContainsString('Bau gestartet: ' . $class->getLabel(), (string) preg_replace('/\s+/', ' ', $output));
        $ships = $this->em->getRepository(Ship::class)->findAll();
        self::assertCount(1, $ships);
        self::assertSame($class, $ships[0]->getShipClass());
    }

    public function test_the_menu_names_the_missing_reason_before_the_choice(): void
    {
        $this->yard($this->home, 3);
        $tree = self::getContainer()->get(ResearchTree::class);

        $output = $this->play(['Schiff bauen', '0', 'Beenden']);

        foreach (ShipClass::cases() as $class) {
            $reason = match (true) {
                $class->getRequiredShipyardLevel() > 3 => sprintf(
                    'Für den Bau (%s) braucht die Raumwerft Stufe %d, sie hat Stufe 3.',
                    $class->getLabel(),
                    $class->getRequiredShipyardLevel(),
                ),
                $class->getTier() > 1 => sprintf(
                    'Für den Bau (%s) fehlt die Forschung %s.',
                    $class->getLabel(),
                    $tree->get((string) $class->getRequiredResearchSlug())->name,
                ),
                default => sprintf('Für den Bau (%s) brauchst du einen freien Captain.', $class->getLabel()),
            };
            self::assertMatchesRegularExpression(
                sprintf('/\] 🔒 %s \([^\n]* — %s/u', preg_quote($class->getLabel(), '/'), preg_quote($reason, '/')),
                $output,
            );
        }
        self::assertSame(0, $this->em->getRepository(Ship::class)->count([]));
    }
}
