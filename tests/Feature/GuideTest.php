<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The guides point at real pages, buttons and fields. This fails when one of
 * them is renamed, so that a guide never points at nothing.
 */
class GuideTest extends TestCase
{
    private const array TARGETS = ['id', 'button', 'section', 'heading', 'aria', 'label', 'link', 'test'];

    private const array STEP = ['id', 'go', 'page', 'target', 'menu', 'dialog', 'title', 'text', 'do', 'wait', 'waitsForFirst', 'missing'];

    /** Where the menu of each kind of user is. */
    private const array MENUS = ['owner' => 'components/app-sidebar', 'portal' => 'layouts/portal-layout'];

    /** @return array<string, array{string}> */
    public static function guides(): array
    {
        return ['owner' => ['owner'], 'portal' => ['portal']];
    }

    #[DataProvider('guides')]
    public function test_guides_are_complete(string $file): void
    {
        $guides = $this->content($file);
        $ids = array_column($guides, 'id');
        $this->assertSame(array_unique($ids), $ids);

        foreach ($guides as $guide) {
            $steps = array_column($guide['steps'], 'id');
            $this->assertSame(array_unique($steps), $steps, "{$guide['id']} uses a step id twice.");

            foreach ($guide['steps'] as $step) {
                $where = "{$file}: {$guide['id']}, {$step['id']}";
                $this->assertSame([], array_diff(array_keys($step), self::STEP), $where);
                $this->assertTrue(isset($step['go']) || (isset($step['title'], $step['text'])), "{$where} says nothing.");

                if (isset($step['wait'])) {
                    $this->assertArrayHasKey('do', $step, "{$where} waits without saying for what.");
                }

                if (is_array($step['missing'] ?? null)) {
                    $this->assertNotEmpty($step['missing']['text'], $where);
                    $this->assertContains($step['missing']['guide'] ?? $ids[0], $ids, $where);
                } else {
                    $this->assertContains($step['missing'] ?? 'skip', ['skip'], $where);
                }
            }
        }
    }

    #[DataProvider('guides')]
    public function test_every_page_exists_and_can_be_reached(string $file): void
    {
        $menu = $this->source(self::MENUS[$file]);
        $pages = $this->content('pages');
        $used = [];

        foreach ($this->steps($file) as $where => $step) {
            foreach (array_filter([$step['go'] ?? null, $step['page'] ?? null, $step['wait']['page'] ?? null]) as $path) {
                $used[$path] = true;
                $this->assertArrayHasKey($path, $pages, "{$where}: {$path} has no name in pages.json.");
                $page = $pages[$path];
                $route = collect(Route::getRoutes()->getRoutes())
                    ->first(fn ($route) => in_array('GET', $route->methods(), true) && '/'.$route->uri() === ($page['route'] ?? $path));
                $this->assertNotNull($route, "{$where}: there is no page {$path}.");
                $this->assertFileExists(resource_path("js/pages/{$page['component']}.tsx"));

                // The page really shows that component.
                [$class] = explode('@', $route->getActionName());
                $this->assertStringContainsString("'{$page['component']}'", (string) file_get_contents((string) (new \ReflectionClass($class))->getFileName()), $where);
            }

            if (isset($step['go'])) {
                $this->assertStringContainsString("title: '{$pages[$step['go']]['name']}'", $menu, "{$where}: not in the menu.");
            }
        }

        $prefix = $file === 'portal' ? '/portal' : '/';
        $this->assertSame([], array_filter(array_keys($used), fn (string $path) => ! str_starts_with($path, $prefix)));
    }

    #[DataProvider('guides')]
    public function test_every_target_is_on_its_page(string $file): void
    {
        $pages = $this->content('pages');

        foreach ($this->steps($file) as $where => $step) {
            // The menus and the header are on every page.
            $source = $this->source(self::MENUS[$file]);

            if (isset($step['page'])) {
                $source .= $this->source("pages/{$pages[$step['page']]['component']}");
            }

            if (str_starts_with($step['page'] ?? '', '/settings/')) {
                $source .= $this->source('layouts/settings/layout');
            }

            foreach ([$step['target'] ?? [], $step['wait']['open'] ?? []] as $targets) {
                foreach (array_is_list($targets) ? $targets : [$targets] as $target) {
                    $this->assertCount(1, $target, $where);
                    $kind = (string) array_key_first($target);
                    $this->assertContains($kind, self::TARGETS, $where);
                    $this->assertTrue($this->has($source, $kind, $target[$kind]), "{$where}: no {$kind} \"{$target[$kind]}\".");
                }
            }
        }
    }

    public function test_the_guide_opens_from_both_headers(): void
    {
        foreach (['components/app-sidebar-header', 'layouts/portal-layout'] as $header) {
            $this->assertStringContainsString('<GuideButton />', (string) file_get_contents(resource_path("js/{$header}.tsx")));
        }
    }

    private function has(string $source, string $kind, string $value): bool
    {
        $text = preg_quote($value, '~');

        return match ($kind) {
            'id' => preg_match("~\bid=[\"']{$text}[\"']~", $source) === 1,
            'test' => str_contains($source, "data-test=\"{$value}\""),
            'aria' => preg_match("~(aria-label|label)=\"{$text}\"~", $source) === 1,
            'section', 'label' => preg_match("~(title|label|aria-label)=\"{$text}\"~", $source) === 1,
            'heading' => preg_match("~(title=\"|name: '|>\s*){$text}~", $source) === 1,
            // Opened from rows, which know the address by its route.
            'link' => str_contains($source, 'href={') || str_contains($source, 'href:'),
            // As the text of an element, or a value it shows.
            default => preg_match("~(>|\}|'|`|^)\s*{$text}~m", $source) === 1,
        };
    }

    /** @return iterable<string, array<string, mixed>> */
    private function steps(string $file): iterable
    {
        foreach ($this->content($file) as $guide) {
            foreach ($guide['steps'] as $step) {
                yield "{$guide['id']}, {$step['id']}" => $step;
            }
        }
    }

    /** @return array<array-key, mixed> */
    private function content(string $file): array
    {
        return json_decode((string) file_get_contents(resource_path("js/content/guides/{$file}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A component with everything of ours that it uses, except the shared
     * controls and the guides themselves.
     *
     * @param  array<string, true>  $seen
     */
    private function source(string $module, array &$seen = []): string
    {
        $file = resource_path("js/{$module}.tsx");

        if (isset($seen[$module]) || preg_match('~^components/(ui|guide)/~', $module) === 1 || ! is_file($file)) {
            return '';
        }

        $seen[$module] = true;
        $source = (string) file_get_contents($file);
        preg_match_all("~from '@/((?:components|pages|layouts)/[^']+)'~", $source, $imports);

        foreach ($imports[1] as $import) {
            $source .= "\n".$this->source($import, $seen);
        }

        return $source;
    }
}
