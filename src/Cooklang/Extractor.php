<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Cooklang;

use HomeSide\RecipeFormats\Cookware;
use HomeSide\RecipeFormats\Ingredient;
use HomeSide\RecipeFormats\RecipeDraft;
use HomeSide\RecipeFormats\Step;
use HomeSide\RecipeFormats\Support\DurationParser;
use HomeSide\RecipeFormats\Timer;

/**
 * Turns a Cooklang document into the canonical draft.
 *
 * Steps keep their Cooklang syntax: the text is what the user edits and what
 * the renderer decorates, so stripping it here would lose the only copy of what
 * was written. Everything the syntax *means* — the ingredient list, the
 * cookware, the timers — is derived from the same text in one pass.
 */
final class Extractor
{
    public const WARNING_INVALID_PREP_TIME = 'invalid_prep_time';

    public const WARNING_INVALID_COOK_TIME = 'invalid_cook_time';

    public function __construct(
        private readonly Parser $parser = new Parser,
        private readonly DurationParser $durations = new DurationParser,
    ) {}

    public function extract(string $content): RecipeDraft
    {
        [$frontMatter, $body] = $this->splitFrontMatter($content);
        [$tokens, $ingredients, $cookware] = $this->tokenize($body);

        $sections = [];
        $steps = [];
        $notes = null;
        $currentSection = null;

        foreach ($tokens as $token) {
            if ($token['type'] === 'section') {
                $currentSection = $token['content'];
                $sections[] = $currentSection;

                continue;
            }

            if ($token['type'] === 'note') {
                $notes = $token['content'];

                continue;
            }

            $steps[] = new Step(
                description: $token['content'],
                section: $currentSection,
                timers: $token['timers'],
            );
        }

        $warnings = [];

        return new RecipeDraft(
            name: $this->string($frontMatter['title'] ?? null) ?? '',
            description: $this->string($frontMatter['description'] ?? null),
            servings: $this->int($frontMatter['servings'] ?? null),
            prepSeconds: $this->duration($frontMatter['prep time'] ?? null, self::WARNING_INVALID_PREP_TIME, $warnings),
            cookSeconds: $this->duration($frontMatter['cook time'] ?? null, self::WARNING_INVALID_COOK_TIME, $warnings),
            difficulty: $this->string($frontMatter['difficulty'] ?? null),
            cuisine: $this->string($frontMatter['cuisine'] ?? null),
            locale: $this->string($frontMatter['locale'] ?? null),
            author: $this->string($frontMatter['author'] ?? null),
            sourceUrl: $this->string($frontMatter['source'] ?? null),
            collectionPath: $this->string($frontMatter['collection'] ?? null),
            tags: $this->tags($frontMatter['tags'] ?? null),
            sections: $sections,
            ingredients: array_values($ingredients),
            steps: $steps,
            cookware: array_values($cookware),
            notes: $notes,
            warnings: $warnings,
        );
    }

    /**
     * @return array{array<string, mixed>, string}
     */
    private function splitFrontMatter(string $content): array
    {
        if (preg_match('/^---\s*\n(.*?)\n---\s*\n?(.*)$/s', $content, $matches) !== 1) {
            return [[], $content];
        }

        return [$this->parseFrontMatter($matches[1]), $matches[2]];
    }

    /**
     * The front matter is the smallest useful subset of YAML: `key: value`,
     * quoted strings, inline `[a, b]` lists and `key:` followed by `  - item`
     * lines. A real parser is not worth a dependency for six fields.
     *
     * @return array<string, mixed>
     */
    private function parseFrontMatter(string $yaml): array
    {
        $result = [];
        $currentKey = null;
        $currentArray = [];

        foreach (explode("\n", $yaml) as $line) {
            if (preg_match('/^  - (.+)$/', $line, $matches) === 1) {
                if ($currentKey !== null) {
                    $currentArray[] = trim($matches[1]);
                }

                continue;
            }

            if (preg_match('/^([a-z_ ]+):\s*(.+)$/', $line, $matches) === 1) {
                if ($currentKey !== null && $currentArray !== []) {
                    $result[$currentKey] = $currentArray;
                }

                $currentKey = trim($matches[1]);
                $value = trim($matches[2]);
                $currentArray = [];

                if ($value === '') {
                    continue;
                }

                $value = $this->unquote($value);

                if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
                    $value = array_values(array_filter(array_map('trim', explode(',', trim($value, '[]')))));
                }

                $result[$currentKey] = $value;
                $currentKey = null;

                continue;
            }

            if (preg_match('/^([a-z_]+):$/', $line, $matches) === 1) {
                if ($currentKey !== null && $currentArray !== []) {
                    $result[$currentKey] = $currentArray;
                }

                $currentKey = trim($matches[1]);
                $currentArray = [];
            }
        }

        if ($currentKey !== null && $currentArray !== []) {
            $result[$currentKey] = $currentArray;
        }

        return $result;
    }

    private function unquote(string $value): string
    {
        $quoted = (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"));

        return $quoted ? substr($value, 1, -1) : $value;
    }

    /**
     * Cooklang's structure, line by line: `== Section ==` opens a section,
     * `> note` is a note, `[- comment -]` is dropped, a blank line closes a
     * step and a trailing backslash continues the same step on the next line.
     *
     * While reading steps it collects the ingredients and cookware once each,
     * because that is what the `@` and `#` references mean: "this recipe uses
     * this", not "this line mentions it again".
     *
     * @return array{list<array{type: string, content: string, timers: list<Timer>}>, array<string, Ingredient>, array<string, Cookware>}
     */
    private function tokenize(string $content): array
    {
        $tokens = [];
        $ingredients = [];
        $cookware = [];
        $currentStep = '';
        $inComment = false;

        $flush = function () use (&$tokens, &$currentStep, &$ingredients, &$cookware): void {
            if ($currentStep === '') {
                return;
            }

            $tokens[] = $this->stepToken(trim($currentStep), $ingredients, $cookware);
            $currentStep = '';
        };

        foreach (explode("\n", $content) as $line) {
            $trimmed = trim($line);

            if ($inComment) {
                if (str_contains($trimmed, '-]')) {
                    $inComment = false;
                }

                continue;
            }

            if ($trimmed === '') {
                $flush();

                continue;
            }

            if (preg_match('/^={1,2}\s+(.+?)\s*$/', $trimmed, $matches) === 1) {
                $flush();
                // `== Dough ==` closes with equals signs and the expression
                // leaves them inside the name: the section would be called
                // "Dough ==". They are trimmed off.
                $tokens[] = ['type' => 'section', 'content' => rtrim(trim($matches[1]), '= '), 'timers' => []];

                continue;
            }

            if ($trimmed === '====') {
                $flush();

                continue;
            }

            if (preg_match('/^>\s*(.+)$/', $trimmed, $matches) === 1) {
                $flush();
                $tokens[] = ['type' => 'note', 'content' => $matches[1], 'timers' => []];

                continue;
            }

            if (str_starts_with($trimmed, '[-')) {
                $flush();

                if (! str_contains($trimmed, '-]')) {
                    $inComment = true;
                }

                continue;
            }

            if (str_ends_with($trimmed, '\\')) {
                $currentStep .= rtrim($trimmed, '\\').' ';

                continue;
            }

            $currentStep .= $trimmed."\n";
        }

        $flush();

        return [$tokens, $ingredients, $cookware];
    }

    /**
     * @param  array<string, Ingredient>  $ingredients
     * @param  array<string, Cookware>  $cookware
     * @return array{type: string, content: string, timers: list<Timer>}
     */
    private function stepToken(string $content, array &$ingredients, array &$cookware): array
    {
        $timers = [];

        foreach ($this->parser->parseSegments($content) as $segment) {
            if ($segment['type'] === 'ingredient') {
                $key = mb_strtolower($segment['content']);

                $ingredients[$key] ??= new Ingredient(
                    name: $segment['content'],
                    quantity: $segment['quantity'],
                    unit: $segment['unit'],
                    preparation: $segment['preparation'],
                );
            }

            if ($segment['type'] === 'cookware') {
                $key = mb_strtolower($segment['content']);

                $cookware[$key] ??= new Cookware(
                    name: $segment['content'],
                    quantity: $segment['quantity'],
                    unit: $segment['unit'],
                );
            }

            if ($segment['type'] === 'timer' && $segment['duration_seconds'] !== null) {
                $timers[] = new Timer(
                    name: $segment['content'] !== '' ? $segment['content'] : null,
                    seconds: $segment['duration_seconds'],
                );
            }
        }

        return ['type' => 'step', 'content' => $content, 'timers' => $timers];
    }

    /** @param  list<string>  $warnings */
    private function duration(mixed $value, string $warning, array &$warnings): ?int
    {
        $raw = $this->string($value);

        if ($raw === null) {
            return null;
        }

        try {
            return $this->durations->parseHuman($raw);
        } catch (\InvalidArgumentException) {
            $warnings[] = $warning;

            return null;
        }
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /** @return list<string> */
    private function tags(mixed $tags): array
    {
        if (is_string($tags)) {
            return array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        if (! is_array($tags)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $tag): string => is_string($tag) ? trim($tag) : '',
            $tags,
        )));
    }
}
