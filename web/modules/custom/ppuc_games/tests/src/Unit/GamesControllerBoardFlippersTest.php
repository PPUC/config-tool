<?php

declare(strict_types=1);

namespace Drupal\Tests\ppuc_games\Unit;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\node\NodeInterface;
use Drupal\ppuc_games\Controller\GamesController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * How "Flippers driven by the boards" reaches io-boards.yaml.
 *
 * Exported as `boardFlippers: true` at the root, next to gameOnSolenoid, and
 * only when ticked: every game that does not use it, and every game saved
 * before the field existed, exports exactly as before.
 */
#[CoversClass(GamesController::class)]
#[Group('ppuc_games')]
class GamesControllerBoardFlippersTest extends TestCase {

  private GamesController $controller;

  protected function setUp(): void {
    parent::setUp();
    $this->controller = (new ReflectionClass(GamesController::class))
      ->newInstanceWithoutConstructor();
  }

  private function export(NodeInterface $node): array {
    $method = (new ReflectionClass(GamesController::class))
      ->getMethod('withBoardFlippers');
    $method->setAccessible(TRUE);
    return $method->invoke($this->controller, [
      'platform' => 'WPC',
      'coinDoorClosedSwitch' => 22,
      'gameOnSolenoid' => 31,
      'debug' => FALSE,
      'boards' => [],
    ], $node);
  }

  private function node(bool $hasField, string|int|null $value = NULL): NodeInterface {
    $node = $this->createMock(NodeInterface::class);
    $node->method('hasField')->willReturn($hasField);
    $item = $this->createMock(FieldItemListInterface::class);
    $item->method('isEmpty')->willReturn($value === NULL);
    // ->value is magic on a field item list; see GamesControllerBoardFlagsTest.
    $item->method('__get')->with('value')->willReturn($value);
    $node->method('get')->willReturn($item);
    return $node;
  }

  public function testTickedExportsBoardFlippersAfterGameOn(): void {
    $yaml = $this->export($this->node(TRUE, '1'));
    $this->assertTrue($yaml['boardFlippers']);
    $keys = array_keys($yaml);
    $this->assertSame(array_search('gameOnSolenoid', $keys, TRUE) + 1,
      array_search('boardFlippers', $keys, TRUE));
  }

  public function testUntickedIsLeftOut(): void {
    $this->assertArrayNotHasKey('boardFlippers', $this->export($this->node(TRUE, '0')));
  }

  public function testAGameSavedBeforeTheFieldIsLeftOut(): void {
    $this->assertArrayNotHasKey('boardFlippers', $this->export($this->node(FALSE)));
    $this->assertArrayNotHasKey('boardFlippers', $this->export($this->node(TRUE)));
  }

}
