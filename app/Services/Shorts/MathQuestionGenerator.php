<?php

namespace App\Services\Shorts;

use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Builds one random question with a computed answer for each maths topic.
 *
 * Lines must stay short (they are drawn on a vertical video) and use only characters that
 * common bold fonts contain. Each topic method returns [lines, answer].
 */
class MathQuestionGenerator
{
    /**
     * @return array{topic: string, lines: list<string>, question: string, answer: string, hash: string}
     */
    public function make(string $topic): array
    {
        if (! isset(PuzzleTopics::MATH[$topic])) {
            throw new InvalidArgumentException("Unknown maths topic [{$topic}].");
        }

        $method = str($topic)->camel()->toString();
        [$lines, $answer] = $this->{$method}();

        return [
            'topic' => $topic,
            'lines' => $lines,
            'question' => implode("\n", $lines),
            'answer' => (string) $answer,
            'hash' => sha1($topic.'|'.implode('|', $lines)),
        ];
    }

    private function arithmetic(): array
    {
        [$a, $b, $c, $d] = [random_int(11, 60), random_int(3, 12), random_int(3, 12), random_int(2, 9)];
        $e = $d * random_int(3, 12);

        return [["{$a} + {$b} × {$c} − {$e} ÷ {$d}", '= ?'], $a + $b * $c - intdiv($e, $d)];
    }

    private function numberSystems(): array
    {
        [$a, $b] = [random_int(9, 63), random_int(5, 31)];

        return [['Binary addition', decbin($a).' + '.decbin($b), 'Answer in base 10'], $a + $b];
    }

    private function fractionsDecimals(): array
    {
        [$b, $d] = Arr::random([[2, 5], [4, 5], [2, 4], [5, 10], [4, 10], [5, 20], [8, 4], [25, 5]]);
        [$a, $c] = [random_int(1, 3 * $b - 1), random_int(1, 3 * $d - 1)];

        return [["{$a}/{$b} + {$c}/{$d} = ?", 'Answer as a decimal'], $this->number($a / $b + $c / $d)];
    }

    private function percentagesRatios(): array
    {
        $price = random_int(2, 60) * 100;
        [$up, $down] = [Arr::random([10, 20, 30, 40, 50]), Arr::random([10, 20, 30, 40, 50])];

        return [
            ["A price of {$price}", "rises by {$up}%", "then falls by {$down}%", 'Final price?'],
            $this->number($price * (100 + $up) * (100 - $down) / 10000),
        ];
    }

    private function factorsMultiples(): array
    {
        $g = random_int(2, 15);
        [$m, $n] = Arr::random([[2, 3], [3, 4], [3, 5], [4, 5], [5, 6], [5, 7], [7, 8], [4, 9], [7, 9], [5, 8]]);
        [$a, $b] = [$g * $m, $g * $n];

        return Arr::random([
            [["LCM of {$a} and {$b} = ?"], $g * $m * $n],
            [["LCM({$a}, {$b})", "÷ HCF({$a}, {$b}) = ?"], $m * $n],
        ]);
    }

    private function exponentsRoots(): array
    {
        [$a, $b, $c] = [random_int(4, 20), random_int(2, 9), random_int(2, 5)];
        $square = $a * $a;

        return [["√{$square} + {$b}² − {$c}³ = ?"], $a + $b ** 2 - $c ** 3];
    }

    private function logarithms(): array
    {
        [$base1, $base2] = [Arr::random([2, 3, 4, 5]), Arr::random([2, 3, 5, 10])];
        [$m, $n] = [random_int(2, 5), random_int(2, 4)];
        $x = $base1 ** $m;
        $y = $base2 ** $n;

        return [["log base {$base1} of {$x}", "+ log base {$base2} of {$y}", '= ?'], $m + $n];
    }

    private function elementaryAlgebra(): array
    {
        [$x, $y] = [random_int(5, 40), random_int(1, 30)];
        [$sum, $difference] = [$x + $y, $x - $y];

        return [["a + b = {$sum}", 'a − b = '.$this->minus($difference), 'a × b = ?'], $x * $y];
    }

    private function linearEquations(): array
    {
        [$x, $c] = [random_int(2, 25), random_int(2, 6)];
        $a = $c + random_int(2, 6);
        $b = random_int(2, 30);
        $d = ($a - $c) * $x + $b;

        return [["{$a}x + {$b} > {$c}x + {$d}", 'Smallest whole', 'number x = ?'], $x + 1];
    }

    private function quadraticEquations(): array
    {
        $p = random_int(2, 30);
        $q = random_int(2, 30);
        [$sum, $product] = [$p + $q, $p * $q];

        return [["x² − {$sum}x + {$product} = 0", 'Larger value of x?'], max($p, $q)];
    }

    private function polynomials(): array
    {
        [$a, $b, $c, $k] = [random_int(2, 6), random_int(2, 9), random_int(2, 20), random_int(2, 5)];

        return [["P(x) = x³ − {$a}x² + {$b}x + {$c}", 'Remainder when divided', "by (x − {$k})?"], $this->minus($k ** 3 - $a * $k ** 2 + $b * $k + $c)];
    }

    private function functionsGraphs(): array
    {
        [$a, $b, $c, $k] = [random_int(2, 9), random_int(1, 20), random_int(1, 12), random_int(2, 9)];

        return [["f(x) = {$a}x + {$b}", "g(x) = x² − {$c}", "f(g({$k})) = ?"], $this->minus($a * ($k * $k - $c) + $b)];
    }

    private function sequencesSeries(): array
    {
        [$start, $step, $grow] = [random_int(1, 20), random_int(2, 9), random_int(1, 6)];
        $terms = [$start];

        for ($i = 0; $i < 5; $i++) {
            $terms[] = end($terms) + $step + $i * $grow;
        }

        return [['What comes next?', implode(', ', array_slice($terms, 0, 5)).', ?'], $terms[5]];
    }

    private function matricesDeterminants(): array
    {
        [$a, $b, $c, $d] = [random_int(2, 12), random_int(1, 9), random_int(1, 9), random_int(2, 12)];

        return [['Find the determinant', "| {$a}   {$b} |", "| {$c}   {$d} |"], $this->minus($a * $d - $b * $c)];
    }

    private function vectors(): array
    {
        [$a, $b, $c, $d, $e, $f] = [random_int(1, 9), random_int(1, 9), random_int(1, 9), random_int(1, 9), random_int(1, 9), random_int(1, 9)];

        return [["u = ({$a}, {$b}, {$c})", "v = ({$d}, {$e}, {$f})", 'Dot product u · v = ?'], $a * $d + $b * $e + $c * $f];
    }

    private function planeGeometry(): array
    {
        [$a, $b, $c] = Arr::random([[3, 4, 5], [5, 12, 13], [8, 15, 17], [7, 24, 25], [20, 21, 29], [9, 40, 41]]);
        $k = random_int(1, 9);
        [$a, $b, $c] = [$a * $k, $b * $k, $c * $k];

        return Arr::random([
            [['Right triangle', "sides {$a} and {$b}", 'Hypotenuse = ?'], $c],
            [['Right triangle', "side {$a}, hypotenuse {$c}", 'Area = ?'], $this->number($a * $b / 2)],
        ]);
    }

    private function solidGeometry(): array
    {
        [$l, $w, $h] = [random_int(3, 15), random_int(3, 15), random_int(3, 15)];

        return [["A box is {$l} × {$w} × {$h}", 'Total surface area?'], 2 * ($l * $w + $l * $h + $w * $h)];
    }

    private function coordinateGeometry(): array
    {
        [$dx, $dy, $distance] = Arr::random([[3, 4, 5], [6, 8, 10], [5, 12, 13], [8, 15, 17], [9, 12, 15], [7, 24, 25]]);
        [$x, $y] = [random_int(1, 12), random_int(1, 12)];
        $x2 = $x + $dx;
        $y2 = $y + $dy;

        return [['Distance between', "A({$x}, {$y}) and B({$x2}, {$y2})", '= ?'], $distance];
    }

    private function trigonometry(): array
    {
        $values = ['sin 30°' => 0.5, 'cos 60°' => 0.5, 'sin 90°' => 1, 'cos 0°' => 1, 'tan 45°' => 1, 'sin 150°' => 0.5, 'cos 180°' => -1, 'sin 270°' => -1];
        [$first, $second] = Arr::random(array_keys($values), 2);
        [$a, $b] = [random_int(1, 20) * 2, random_int(1, 20) * 2];

        return [["{$a} {$first}", "+ {$b} {$second}", '= ?'], $this->number($a * $values[$first] + $b * $values[$second])];
    }

    private function setTheory(): array
    {
        $both = random_int(3, 15);
        [$a, $b] = [$both + random_int(4, 30), $both + random_int(4, 30)];
        $neither = random_int(2, 15);
        $total = $a + $b - $both + $neither;

        return [["{$total} students", "{$a} like Maths", "{$b} like Art", "{$both} like both", 'How many like neither?'], $neither];
    }

    private function mathematicalLogic(): array
    {
        $operators = [
            'AND' => fn (bool $a, bool $b): bool => $a && $b,
            'OR' => fn (bool $a, bool $b): bool => $a || $b,
            'XOR' => fn (bool $a, bool $b): bool => $a !== $b,
            'IMPLIES' => fn (bool $a, bool $b): bool => ! $a || $b,
        ];
        [$p, $q, $r] = [(bool) random_int(0, 1), (bool) random_int(0, 1), (bool) random_int(0, 1)];
        [$first, $second] = [Arr::random(array_keys($operators)), Arr::random(array_keys($operators))];
        $not = (bool) random_int(0, 1);
        $result = $operators[$second]($operators[$first]($p, $q), $not ? ! $r : $r);
        $word = fn (bool $value): string => $value ? 'TRUE' : 'FALSE';

        return [
            ["P is {$word($p)}", "Q is {$word($q)}", "R is {$word($r)}", "(P {$first} Q)", $second.($not ? ' (NOT R)' : ' R'), 'TRUE or FALSE?'],
            $word($result),
        ];
    }

    private function combinatorics(): array
    {
        $n = random_int(5, 30);
        $k = random_int(2, 3);
        $teams = $k === 2 ? intdiv($n * ($n - 1), 2) : intdiv($n * ($n - 1) * ($n - 2), 6);
        $name = Arr::random(['players', 'students', 'friends', 'dancers', 'singers', 'runners']);

        return [['How many ways to pick', "{$k} of {$n} {$name}?"], $teams];
    }

    private function probability(): array
    {
        [$red, $blue] = [random_int(2, 12), random_int(2, 12)];
        $total = $red + $blue;

        return [
            ["{$red} red and {$blue} blue balls", 'Draw 2 without return', 'Chance both are red?'],
            $this->fraction($red * ($red - 1), $total * ($total - 1)),
        ];
    }

    private function descriptiveStatistics(): array
    {
        $mean = random_int(15, 60);
        $offsets = [random_int(-9, 9), random_int(-9, 9), random_int(-9, 9), random_int(-9, 9)];
        $values = array_map(fn (int $offset): int => $mean + $offset, $offsets);
        $values[] = $mean * 5 - array_sum($values);

        return [['Find the mean of', implode(', ', $values)], $mean];
    }

    private function inferentialStatistics(): array
    {
        [$sigma, $root] = [random_int(2, 20) * 2, Arr::random([4, 5, 8, 10, 20])];
        $n = $root * $root;
        $mean = random_int(40, 90);

        return [["Mean {$mean}, SD {$sigma}", "sample size {$n}", 'Standard error = ?'], $this->number($sigma / $root)];
    }

    private function differentialCalculus(): array
    {
        [$a, $b, $c, $k] = [random_int(2, 7), random_int(2, 9), random_int(2, 20), random_int(1, 6)];

        return [["f(x) = {$a}x³ + {$b}x² − {$c}x", "f '({$k}) = ?"], $this->minus(3 * $a * $k ** 2 + 2 * $b * $k - $c)];
    }

    private function integralCalculus(): array
    {
        [$a, $b, $k] = [random_int(1, 9), random_int(1, 20), random_int(2, 8)];
        $coefficient = 3 * $a;
        $linear = 2 * $b;

        return [["∫ ({$coefficient}x² + {$linear}x) dx", "from 0 to {$k}", '= ?'], $a * $k ** 3 + $b * $k ** 2];
    }

    private function multivariableCalculus(): array
    {
        [$a, $b, $x, $y] = [random_int(2, 9), random_int(2, 9), random_int(1, 6), random_int(1, 6)];

        return [["f(x,y) = {$a}x²y + {$b}y³", 'Partial derivative in x', "at ({$x}, {$y}) = ?"], 2 * $a * $x * $y];
    }

    private function differentialEquations(): array
    {
        [$k, $start] = [random_int(2, 9), random_int(2, 30)];
        $t = random_int(1, 4);
        $power = $k * $t;

        return [["dy/dt = {$k}y", "y(0) = {$start}", "y({$t}) = ?"], "{$start}e^{$power}"];
    }

    private function linearAlgebra(): array
    {
        [$a, $b] = [random_int(2, 15), random_int(2, 15)];
        $c = random_int(1, 9);

        return Arr::random([
            [['Matrix rows', "({$a}, {$c}) and (0, {$b})", 'Sum of eigenvalues?'], $a + $b],
            [['Matrix rows', "({$a}, {$c}) and (0, {$b})", 'Product of eigenvalues?'], $a * $b],
        ]);
    }

    private function numberTheory(): array
    {
        [$base, $power, $modulus] = [random_int(2, 12), random_int(10, 60), Arr::random([5, 7, 11, 13])];
        $result = 1;

        for ($i = 0; $i < $power; $i++) {
            $result = ($result * $base) % $modulus;
        }

        return [['Remainder when', "{$base}^{$power}", "is divided by {$modulus}?"], $result];
    }

    private function abstractAlgebra(): array
    {
        $n = random_int(8, 90);
        $a = random_int(2, $n - 1);

        return [["In the group Z{$n}", '(addition mod '.$n.')', "what is the order of {$a}?"], intdiv($n, $this->gcd($a, $n))];
    }

    private function realAnalysis(): array
    {
        [$a, $b, $c, $d] = [random_int(2, 30), random_int(1, 20), random_int(2, 30), random_int(1, 20)];

        return [['Limit as n → ∞ of', "({$a}n² + {$b})", "÷ ({$c}n² + {$d}n)"], $this->fraction($a, $c)];
    }

    private function complexAnalysis(): array
    {
        [$a, $b, $c, $d] = [random_int(1, 9), random_int(1, 9), random_int(1, 9), random_int(1, 9)];
        $real = $a * $c - $b * $d;
        $imaginary = $a * $d + $b * $c;

        return [["({$a} + {$b}i)({$c} + {$d}i)", '= ?'], $this->minus($real)." + {$imaginary}i"];
    }

    private function topology(): array
    {
        $vertices = random_int(6, 40);
        $faces = random_int(5, 40);
        $holes = random_int(0, 3);
        $edges = $vertices + $faces - 2 + 2 * $holes;

        return [['A closed surface mesh', "V = {$vertices}, E = {$edges}, F = {$faces}", 'How many holes?'], $holes];
    }

    private function differentialGeometry(): array
    {
        $radius = random_int(2, 60);

        return Arr::random([
            [['Gaussian curvature', "of a sphere of radius {$radius}"], '1/'.($radius ** 2)],
            [['Curvature of a circle', "of radius {$radius}"], "1/{$radius}"],
            [['Mean curvature size', 'of a cylinder', "of radius {$radius}"], '1/'.(2 * $radius)],
        ]);
    }

    private function graphTheory(): array
    {
        $n = random_int(5, 40);
        $m = random_int(3, 30);

        return Arr::random([
            [['A complete graph has', "{$n} vertices", 'How many edges?'], intdiv($n * ($n - 1), 2)],
            [["Complete bipartite K({$m},{$n})", 'How many edges?'], $m * $n],
            [['A tree has', "{$n} vertices", 'Sum of all degrees?'], 2 * ($n - 1)],
        ]);
    }

    private function numericalAnalysis(): array
    {
        $n = random_int(5, 400);
        $guess = max(2, (int) round(sqrt($n)) + random_int(-1, 1));
        $next = ($guess + $n / $guess) / 2;

        return [["Newton step for √{$n}", "starting at x = {$guess}", 'Next x (2 decimals)?'], number_format($next, 2, '.', '')];
    }

    private function optimization(): array
    {
        [$p, $q, $limit] = [random_int(2, 12), random_int(2, 12), random_int(6, 30)];
        $cap = random_int(2, $limit - 2);
        $best = max($p * $cap + $q * ($limit - $cap), $q * $limit);

        return [["Maximise {$p}x + {$q}y", "x + y ≤ {$limit}", "x ≤ {$cap}", 'x ≥ 0, y ≥ 0'], $best];
    }

    private function gameTheory(): array
    {
        do {
            [$a, $b, $c, $d] = [random_int(1, 9), random_int(1, 9), random_int(1, 9), random_int(1, 9)];
            $maximin = max(min($a, $b), min($c, $d));
        } while ($maximin !== min(max($a, $c), max($b, $d)));

        return [['Zero-sum game payoffs', "Row 1:  {$a}   {$b}", "Row 2:  {$c}   {$d}", 'Value of the game?'], $maximin];
    }

    private function informationTheory(): array
    {
        $bits = random_int(2, 12);
        $count = random_int(2, 40);
        $outcomes = 2 ** $bits;

        return [["{$count} symbols, each one of", "{$outcomes} equally likely", 'Total information in bits?'], $count * $bits];
    }

    private function chaosTheory(): array
    {
        $r = Arr::random([2, 3, 4]);
        $x = Arr::random([0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9]);
        $steps = random_int(1, 2);
        $value = $x;

        for ($i = 0; $i < $steps; $i++) {
            $value = $r * $value * (1 - $value);
        }

        $start = Arr::random(['Logistic map', 'Population model', 'Chaos map', 'Iterate the map']);

        return [[$start, "x → {$r}x(1 − x)", "start x = {$x}", 'x after '.$steps.($steps === 1 ? ' step?' : ' steps?')], $this->number($value)];
    }

    private function gcd(int $a, int $b): int
    {
        return $b === 0 ? abs($a) : $this->gcd($b, $a % $b);
    }

    private function fraction(int $numerator, int $denominator): string
    {
        $divisor = $this->gcd($numerator, $denominator);
        $numerator = intdiv($numerator, $divisor);
        $denominator = intdiv($denominator, $divisor);

        return $denominator === 1 ? (string) $numerator : "{$numerator}/{$denominator}";
    }

    private function number(float $value): string
    {
        return $this->minus(round($value, 4));
    }

    private function minus(int|float $value): string
    {
        return str_replace('-', '−', (string) $value);
    }
}
