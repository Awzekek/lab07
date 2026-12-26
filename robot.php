<?php
declare(strict_types=1);

// Лабораторная работа №7: Робот в лабиринте (правило правой руки)
// Координаты: [row, col], нумерация с 0. Направления: 0=N, 1=E, 2=S, 3=W.

const ROBOT_DIRS = [[-1, 0], [0, 1], [1, 0], [0, -1]];
const ROBOT_DIR_NAMES = ['N', 'E', 'S', 'W'];

/**
 * Поворот робота на $quarterTurns четвертей оборота по часовой стрелке.
 * Поддерживает отрицательные значения (поворот налево).
 */
function turnRobot(int $direction, int $quarterTurns): int {
    return (($direction + $quarterTurns) % 4 + 4) % 4;
}

/**
 * Проверка допустимости шага в клетку ($row, $col).
 * Сначала проверяются границы карты, затем отсутствие стены.
 */
function canStep(array $map, int $row, int $col): bool {
    if ($row < 0 || $row >= count($map)) {
        return false;
    }
    if ($col < 0 || $col >= strlen($map[$row])) {
        return false;
    }
    return $map[$row][$col] !== '#';
}

/**
 * Проверка достижения целевой клетки.
 */
function atGoal(array $position, array $goal): bool {
    return $position === $goal;
}

/**
 * Валидация карты и поиск координат S и G.
 *
 * @param array<int, mixed> $lines
 * @return array{map: array<int, string>, start: array{0:int, 1:int}, goal: array{0:int, 1:int}}
 */
function validateRobotMap(array $lines): array {
    if (count($lines) === 0) {
        throw new InvalidArgumentException('Ошибка входа: пустая карта.');
    }

    $normalized = array_values($lines);
    if (!is_string($normalized[0]) || strlen($normalized[0]) === 0) {
        throw new InvalidArgumentException('Ошибка входа: пустая строка в карте.');
    }

    $width = strlen($normalized[0]);
    $starts = [];
    $goals = [];

    foreach ($normalized as $row => $line) {
        if (!is_string($line)) {
            throw new InvalidArgumentException("Ошибка входа: строка {$row} не является строкой.");
        }
        if (strlen($line) !== $width) {
            throw new InvalidArgumentException(
                "Ошибка входа: разная длина строк (ожидалось {$width}, в строке {$row} получено " . strlen($line) . ').'
            );
        }
        for ($col = 0; $col < $width; $col++) {
            $ch = $line[$col];
            if ($ch !== '#' && $ch !== '.' && $ch !== 'S' && $ch !== 'G') {
                throw new InvalidArgumentException(
                    "Ошибка входа: недопустимый символ '{$ch}' в координатах [{$row}, {$col}]."
                );
            }
            if ($ch === 'S') {
                $starts[] = [$row, $col];
            } elseif ($ch === 'G') {
                $goals[] = [$row, $col];
            }
        }
    }

    if (count($starts) === 0) {
        throw new InvalidArgumentException('Ошибка входа: на карте отсутствует старт S.');
    }
    if (count($starts) > 1) {
        throw new InvalidArgumentException('Ошибка входа: на карте найдено более одного старта S (' . count($starts) . ').');
    }
    if (count($goals) === 0) {
        throw new InvalidArgumentException('Ошибка входа: на карте отсутствует цель G.');
    }
    if (count($goals) > 1) {
        throw new InvalidArgumentException('Ошибка входа: на карте найдено более одной цели G (' . count($goals) . ').');
    }

    return [
        'map' => $normalized,
        'start' => $starts[0],
        'goal' => $goals[0],
    ];
}

/**
 * Проверка корректности найденного маршрута:
 * каждый переход ведёт в соседнюю по стороне свободную клетку внутри карты.
 */
function verifyPath(array $map, array $path): bool {
    if (count($path) === 0) {
        return false;
    }
    if (!canStep($map, $path[0][0], $path[0][1])) {
        return false;
    }
    for ($i = 1; $i < count($path); $i++) {
        $prev = $path[$i - 1];
        $curr = $path[$i];
        $dist = abs($curr[0] - $prev[0]) + abs($curr[1] - $prev[1]);
        if ($dist !== 1 || !canStep($map, $curr[0], $curr[1])) {
            return false;
        }
    }
    return true;
}

/**
 * Контроллер робота по правилу правой руки.
 * Порядок проверки направлений: направо (+1), прямо (0), налево (-1), назад (+2).
 *
 * @param array<int, mixed> $lines
 * @return array<string, mixed>
 */
function runRightHand(array $lines, int $startDirection = 1): array {
    if ($startDirection < 0 || $startDirection > 3) {
        return [
            'status' => 'error',
            'error' => 'Ошибка входа: начальное направление должно быть в диапазоне 0..3.',
            'path' => [],
            'moves' => null,
            'checks' => 0,
            'valid_path' => false,
        ];
    }

    try {
        $parsed = validateRobotMap($lines);
    } catch (InvalidArgumentException $e) {
        return [
            'status' => 'error',
            'error' => $e->getMessage(),
            'path' => [],
            'moves' => null,
            'checks' => 0,
            'valid_path' => false,
        ];
    }

    $map = $parsed['map'];
    $pos = $parsed['start'];
    $goal = $parsed['goal'];
    $direction = $startDirection;

    $path = [$pos];
    $visitedStates = [];
    $checks = 0;

    while (true) {
        if (atGoal($pos, $goal)) {
            return [
                'status' => 'found',
                'path' => $path,
                'moves' => count($path) - 1,
                'checks' => $checks,
                'valid_path' => verifyPath($map, $path),
            ];
        }

        $stateKey = "{$pos[0]},{$pos[1]},{$direction}";
        if (isset($visitedStates[$stateKey])) {
            return [
                'status' => 'cycle',
                'path' => $path,
                'moves' => count($path) - 1,
                'checks' => $checks,
                'valid_path' => verifyPath($map, $path),
            ];
        }
        $visitedStates[$stateKey] = true;

        $moved = false;
        foreach ([1, 0, -1, 2] as $rotation) { // направо, прямо, налево, назад
            $nextDir = turnRobot($direction, $rotation);
            $nextRow = $pos[0] + ROBOT_DIRS[$nextDir][0];
            $nextCol = $pos[1] + ROBOT_DIRS[$nextDir][1];
            $checks++;

            if (canStep($map, $nextRow, $nextCol)) {
                $direction = $nextDir;
                $pos = [$nextRow, $nextCol];
                $path[] = $pos;
                $moved = true;
                break;
            }
        }

        if (!$moved) {
            return [
                'status' => 'trapped',
                'path' => $path,
                'moves' => count($path) - 1,
                'checks' => $checks,
                'valid_path' => verifyPath($map, $path),
            ];
        }
    }
}

/**
 * Форматирование маршрута в читаемую строку координат.
 */
function formatPath(array $path): string {
    return implode(' -> ', array_map(
        static fn(array $p): string => "[{$p[0]},{$p[1]}]",
        $path
    ));
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $validCases = [
        'A (Прямой коридор)' => [
            '#######',
            '#S...G#',
            '#######',
        ],
        'B (Коридор с поворотами)' => [
            '#######',
            '#S#..G#',
            '#.#.#.#',
            '#...#.#',
            '#######',
        ],
        'C (Изолированный старт)' => [
            '#####',
            '#S#G#',
            '#####',
        ],
        'D (Цель внутри комнаты)' => [
            '#######',
            '#S....#',
            '#.....#',
            '#..G..#',
            '#.....#',
            '#.....#',
            '#######',
        ],
        'E (Отсутствие внешних стен)' => [
            'S.G',
        ],
        'Вариант 3 (Индивидуальная карта)' => [
            '########',
            '#S..#G.#',
            '#...#..#',
            '#...#..#',
            '########',
        ],
    ];

    echo "=== ПРОВЕРКА КОРРЕКТНЫХ КАРТ (A-E и Вариант 3) ===\n";
    foreach ($validCases as $name => $lines) {
        $res = runRightHand($lines);
        echo "\n[{$name}]\n";
        echo "status: {$res['status']} | moves: {$res['moves']} | checks: {$res['checks']} | valid_path: "
            . ($res['valid_path'] ? 'yes' : 'no') . "\n";
        echo "path (" . count($res['path']) . " coords): " . formatPath($res['path']) . "\n";
    }

    $invalidCases = [
        'F1 (Пустой ввод)' => [],
        'F2 (Разные длины строк)' => ['###', '#S.G#'],
        'F3 (Отсутствует G)' => ['#####', '#S..#', '#####'],
        'F4 (Два старта S)' => ['#####', '#SSG#', '#####'],
        'F5 (Неизвестный символ)' => ['#####', '#S?G#', '#####'],
    ];

    echo "\n=== ПРОВЕРКА НЕКОРРЕКТНЫХ ВХОДОВ (F) ===\n";
    foreach ($invalidCases as $name => $lines) {
        $res = runRightHand($lines);
        echo "[{$name}] status: {$res['status']} | {$res['error']}\n";
    }

    // Если рядом лежит maze.php, выводим сравнение BFS и Right Hand для Варианта 3
    $mazeFile = __DIR__ . '/maze.php';
    if (file_exists($mazeFile)) {
        require_once $mazeFile;
        $variant3 = $validCases['Вариант 3 (Индивидуальная карта)'];
        $parsedMaze = parseMaze($variant3);
        $bfsRes = bfs($parsedMaze);
        $rhRes = runRightHand($variant3);

        echo "\n=== СРАВНЕНИЕ НА КАРТЕ ВАРИАНТА 3 (BFS из maze.php vs robot.php) ===\n";
        echo "BFS: " . json_encode($bfsRes, JSON_UNESCAPED_UNICODE) . "\n";
        echo "Right Hand: " . json_encode([
            'status' => $rhRes['status'],
            'moves' => $rhRes['moves'],
            'checks' => $rhRes['checks'],
            'path' => $rhRes['path'],
        ], JSON_UNESCAPED_UNICODE) . "\n";
    }
}
