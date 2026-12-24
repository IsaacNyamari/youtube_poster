<?php

namespace App\Services\Shorts;

/**
 * Every kind of video a user can ask for. The key is stored on the video, the value is shown to people.
 */
class PuzzleTopics
{
    public const ODD_ONE_OUT = 'odd_one_out';

    public const BIBLE_QUIZ = 'bible_quiz';

    public const BIBLE_VERSE = 'bible_verse';

    /**
     * Bible videos are made by the Bible module, so they are not offered as topics to generate.
     *
     * @var array<string, string>
     */
    public const BIBLE = [
        self::BIBLE_QUIZ => 'Bible Quiz',
        self::BIBLE_VERSE => 'Verse of the Day',
    ];

    /**
     * @var array<string, string>
     */
    public const MATH = [
        'arithmetic' => 'Arithmetic',
        'number_systems' => 'Number Systems',
        'fractions_decimals' => 'Fractions and Decimals',
        'percentages_ratios' => 'Percentages and Ratios',
        'factors_multiples' => 'Factors and Multiples',
        'exponents_roots' => 'Exponents and Roots',
        'logarithms' => 'Logarithms',
        'elementary_algebra' => 'Elementary Algebra',
        'linear_equations' => 'Linear Equations and Inequalities',
        'quadratic_equations' => 'Quadratic Equations',
        'polynomials' => 'Polynomials',
        'functions_graphs' => 'Functions and Graphs',
        'sequences_series' => 'Sequences and Series',
        'matrices_determinants' => 'Matrices and Determinants',
        'vectors' => 'Vectors',
        'plane_geometry' => 'Plane Geometry',
        'solid_geometry' => 'Solid Geometry',
        'coordinate_geometry' => 'Coordinate Geometry',
        'trigonometry' => 'Trigonometry',
        'set_theory' => 'Set Theory',
        'mathematical_logic' => 'Mathematical Logic',
        'combinatorics' => 'Combinatorics',
        'probability' => 'Probability',
        'descriptive_statistics' => 'Descriptive Statistics',
        'inferential_statistics' => 'Inferential Statistics',
        'differential_calculus' => 'Differential Calculus',
        'integral_calculus' => 'Integral Calculus',
        'multivariable_calculus' => 'Multivariable Calculus',
        'differential_equations' => 'Differential Equations',
        'linear_algebra' => 'Linear Algebra',
        'number_theory' => 'Number Theory',
        'abstract_algebra' => 'Abstract Algebra',
        'real_analysis' => 'Real Analysis',
        'complex_analysis' => 'Complex Analysis',
        'topology' => 'Topology',
        'differential_geometry' => 'Differential Geometry',
        'graph_theory' => 'Graph Theory',
        'numerical_analysis' => 'Numerical Analysis',
        'optimization' => 'Optimization and Linear Programming',
        'game_theory' => 'Game Theory',
        'information_theory' => 'Information Theory',
        'chaos_theory' => 'Chaos Theory and Dynamical Systems',
    ];

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [self::ODD_ONE_OUT => 'Find the Odd Number (visual puzzle)'] + self::MATH;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function label(string $topic): string
    {
        return self::all()[$topic] ?? self::BIBLE[$topic] ?? $topic;
    }
}
