<?php

declare(strict_types=1);

namespace Drupal\Tests\ppuc_games\Unit;

use Drupal\ppuc_games\WiringDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The wiring document someone rebuilds a machine from.
 *
 * What matters is that every device lands on the port labelled on the board.
 * The YAML only knows GPIOs, and on IO_16x8_matrix and Out_8x10 they run
 * against the ports, so a document that got this wrong would have every output
 * on such a board wired to its mirror image.
 */
#[CoversClass(WiringDocument::class)]
#[Group('ppuc_games')]
class WiringDocumentTest extends TestCase {

  private const IO_16_8_1 = [
    1 => 3, 2 => 4, 3 => 5, 4 => 6, 5 => 7, 6 => 8, 7 => 9, 8 => 10,
    9 => 11, 10 => 12, 11 => 13, 12 => 14, 13 => 15, 14 => 16, 15 => 17, 16 => 18,
    17 => 19, 18 => 20, 19 => 21, 20 => 22, 21 => 23, 22 => 24, 23 => 26, 24 => 27,
    25 => 29,
  ];

  private const IO_16X8_MATRIX = [
    1 => 3, 2 => 4, 3 => 5, 4 => 6, 5 => 7, 6 => 8, 7 => 9, 8 => 10,
    9 => 11, 10 => 12, 11 => 13, 12 => 14, 13 => 15, 14 => 16, 15 => 17, 16 => 18,
    17 => 27, 18 => 26, 19 => 24, 20 => 23, 21 => 22, 22 => 21, 23 => 20, 24 => 19,
    25 => 29,
  ];

  private const OUT_8X10 = [
    1 => 12, 2 => 11, 3 => 10, 4 => 9, 5 => 8, 6 => 7, 7 => 6, 8 => 5, 9 => 4, 10 => 3,
    11 => 24, 12 => 23, 13 => 22, 14 => 21, 15 => 20, 16 => 19, 17 => 18, 18 => 17,
    25 => 29,
  ];

  private function render(array $yaml, array $hardware, array $wireColors = []): string {
    return (new WiringDocument('Test Game', $yaml + ['platform' => 'WPC'], $hardware, $wireColors))->render();
  }

  public function testDevicesAreListedByPort(): void {
    $md = $this->render([
      'boards' => [['description' => 'Cabinet', 'number' => 1]],
      'switches' => [
        ['description' => 'Start | Button', 'number' => 13, 'board' => 1, 'port' => 4, 'button' => TRUE],
        ['description' => 'Tilt', 'number' => 14, 'board' => 1, 'port' => 3],
      ],
      'pwmOutput' => [
        ['description' => 'Flipper', 'type' => 'coil', 'number' => 47, 'board' => 1, 'port' => 19, 'stopSwitches' => [14]],
      ],
      'ledStripes' => [],
    ], [1 => ['type' => 'IO_16_8_1', 'mapping' => self::IO_16_8_1]]);

    $this->assertStringContainsString('| 1 | 14 | Tilt |  |', $md);
    $this->assertStringContainsString('| 2 | 13 | Start \| Button | cabinet button |', $md);
    $this->assertLessThan(strpos($md, '| 2 | 13'), strpos($md, '| 1 | 14'));
    $this->assertStringNotContainsString('GPIO', $md);
    $this->assertStringContainsString('| 17 | 47 | coil | Flipper | 14 (Tilt, board 1) |', $md);
    $this->assertStringContainsString('- Address: 1 (selector value `001`)', $md);
    $this->assertStringContainsString("### Free ports\n\n3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 18, 19, 20, 21, 22, 23, 24, 25\n", $md);
  }

  public function testOutputsFollowThePortNotTheGpioOnAnIo16x8Matrix(): void {
    $md = $this->render([
      'boards' => [['description' => 'Matrix', 'number' => 0]],
      'pwmOutput' => [
        ['description' => 'Low GPIO', 'type' => 'coil', 'number' => 1, 'board' => 0, 'port' => 19],
        ['description' => 'High GPIO', 'type' => 'coil', 'number' => 2, 'board' => 0, 'port' => 27],
      ],
    ], [0 => ['type' => 'IO_16x8_matrix', 'mapping' => self::IO_16X8_MATRIX]]);

    $this->assertStringContainsString('| 17 | 2 | coil | High GPIO |', $md);
    $this->assertStringContainsString('| 24 | 1 | coil | Low GPIO |', $md);
    $this->assertLessThan(strpos($md, '| 24 |'), strpos($md, '| 17 |'));
  }

  public function testStrobedSwitchMatrixPositionsBecomeStrobeAndReturn(): void {
    $md = $this->render([
      'boards' => [['description' => 'Matrix', 'number' => 0]],
      'switchMatrix' => [
        'description' => 'Playfield',
        'board' => 0,
        'activeLow' => TRUE,
        'rows' => 8,
        'switches' => [
          ['description' => 'Column 3 row 2', 'number' => 32, 'board' => 0, 'port' => 17],
        ],
      ],
    ], [0 => ['type' => 'IO_16x8_matrix', 'mapping' => self::IO_16X8_MATRIX]]);

    $this->assertStringContainsString('| 32 | Column 3 row 2 | 19 | 2 | 17 |', $md);
    $this->assertStringContainsString("- Column (strobe) lines: ports 17, 18, 19, 20, 21, 22, 23, 24\n", $md);
    $this->assertStringContainsString("- Row (return) lines: ports 1, 2, 3, 4, 5, 6, 7, 8\n", $md);
    // All eight strobes and the eight returns are taken, the rest are free.
    $this->assertStringContainsString("### Free ports\n\n9, 10, 11, 12, 13, 14, 15, 16, 25\n", $md);
  }

  public function testIo16_8_1MatrixUsesTheTopInputs(): void {
    $md = $this->render([
      'boards' => [['description' => 'Board', 'number' => 1]],
      'switchMatrix' => [
        'description' => 'M',
        'board' => 1,
        'rows' => 4,
        'switches' => [
          ['description' => 'First', 'number' => 12, 'board' => 1, 'port' => 3],
          ['description' => 'Impossible', 'number' => 14, 'board' => 1, 'port' => 25],
        ],
      ],
    ], [1 => ['type' => 'IO_16_8_1', 'mapping' => self::IO_16_8_1]]);

    $this->assertStringContainsString("- Column (strobe) lines: ports 13, 14, 15, 16\n", $md);
    $this->assertStringContainsString("- Row (return) lines: ports 9, 10, 11, 12\n", $md);
    $this->assertStringContainsString('| 12 | First | 13 | 12 | 3 |', $md);
    $this->assertStringContainsString('| 14 | Impossible | **7 - no such line on this board** | 10 | 25 |', $md);
  }

  public function testLampMatrixColumnsAreHighSideAndRowsLowSide(): void {
    $md = $this->render([
      'boards' => [['description' => 'Lamps', 'number' => 2]],
      'lampMatrix' => [
        'description' => 'Lamp matrix',
        'board' => 2,
        'rows' => 8,
        'lamps' => [
          ['description' => 'Lamp 11', 'number' => 11, 'port' => 0],
          ['description' => 'Lamp 28', 'number' => 28, 'port' => 15],
        ],
      ],
    ], [2 => ['type' => 'Out_8x10', 'mapping' => self::OUT_8X10]]);

    $this->assertStringContainsString('| 11 | Lamp 11 | 11 | 1 | 0 |', $md);
    $this->assertStringContainsString('| 28 | Lamp 28 | 12 | 8 | 15 |', $md);
    $this->assertStringContainsString("### Free ports\n\n9, 10, 25\n", $md);
  }

  public function testLedStringListsItsLedsInStringOrder(): void {
    $md = $this->render([
      'boards' => [['description' => 'PF', 'number' => 3]],
      'ledStripes' => [[
        'description' => 'GI',
        'board' => 3,
        'port' => 29,
        'ledType' => 'GRB',
        'amount' => 20,
        'segments' => [['number' => 1, 'from' => 10, 'to' => 19]],
        'lamps' => [['description' => 'Second', 'number' => 5, 'ledNumber' => 2, 'color' => 'FF0000']],
        'flashers' => [],
        'gi' => [['description' => 'First', 'number' => 1, 'ledNumber' => 0, 'color' => 'FFFFFF']],
      ]],
    ], [3 => ['type' => 'Opto_16', 'mapping' => array_slice(self::IO_16_8_1, 0, 16, TRUE) + [25 => 29]]]);

    $this->assertStringContainsString('- Port: 25', $md);
    // Segments are effect configuration, not wiring.
    $this->assertStringNotContainsString('Segment', $md);
    // The LED's color is configuration, not wiring.
    $this->assertStringContainsString("| Position on string | Number | Role | Description |\n|---|---|---|---|\n| 0 | 1 | GI | First |\n| 2 | 5 | lamp | Second |\n", $md);
    $this->assertStringNotContainsString('FF0000', $md);
    $this->assertStringContainsString("### Free ports\n\n1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16\n", $md);
  }

  public function testWireColumnsOnlyWhereAColorIsKnown(): void {
    $md = $this->render([
      'boards' => [['description' => 'Cabinet', 'number' => 1]],
      'switches' => [
        ['description' => 'Tilt', 'number' => 14, 'board' => 1, 'port' => 3],
        ['description' => 'Start', 'number' => 13, 'board' => 1, 'port' => 4],
      ],
      'pwmOutput' => [
        ['description' => 'Knocker', 'type' => 'coil', 'number' => 7, 'board' => 1, 'port' => 19],
      ],
      'switchMatrix' => [
        'description' => 'M',
        'board' => 1,
        'rows' => 4,
        'switches' => [['description' => 'Trough', 'number' => 12, 'board' => 1, 'port' => 3]],
      ],
    ], [1 => ['type' => 'IO_16_8_1', 'mapping' => self::IO_16_8_1]], [
      // Tilt only; Start has none. The knocker's GPIO is 19, its port 17.
      'ports' => [1 => [3 => ['Gry-Yel', 'Blk'], 19 => [NULL, NULL]]],
      'matrix' => [3 => ['Grn-Brn', 'Wht-Red']],
    ]);

    $this->assertStringContainsString("| Port | Switch | Description | Notes | Wire (input) | Wire (ground) |\n|---|---|---|---|---|---|\n| 1 | 14 | Tilt |  | Gry-Yel | Blk |\n| 2 | 13 | Start |  |  |  |\n", $md);
    // No output has a color, so the output table has no wire columns.
    $this->assertStringContainsString("| Port | Number | Type | Description | Stop switches |\n|---|---|---|---|---|\n| 17 | 7 | coil | Knocker |  |\n", $md);
    $this->assertStringContainsString('| 12 | Trough | 13 | 12 | 3 | Grn-Brn | Wht-Red |', $md);
  }

  public function testUnknownBoardTypeStillUsesPorts(): void {
    $md = $this->render([
      'boards' => [['description' => 'Custom', 'number' => 4, 'virtual' => TRUE]],
      'switches' => [['description' => 'S', 'number' => 1, 'board' => 4, 'port' => 7]],
    ], [4 => ['type' => 'Homemade', 'mapping' => [3 => 7]]]);

    $this->assertStringContainsString('| 3 | 1 | S |', $md);
    $this->assertStringContainsString('**Virtual:**', $md);
    $this->assertStringNotContainsString('Free ports', $md);
  }

  public function testGameWithoutBoards(): void {
    $md = $this->render(['boards' => []], []);
    $this->assertStringContainsString('_This game has no I/O boards._', $md);
  }

}
