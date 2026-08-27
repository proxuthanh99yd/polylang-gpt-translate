<?php

class YoastTermOptionMergeWpTest extends WP_UnitTestCase
{
    private string $taxonomy = 'plgt_wp_test_tax';

    public function setUp(): void
    {
        parent::setUp();
        register_taxonomy($this->taxonomy, 'post');
    }

    public function tearDown(): void
    {
        delete_option('wpseo_taxonomy_meta');
        unregister_taxonomy($this->taxonomy);
        parent::tearDown();
    }

    public function testYoastTermUpdatePreservesUnrelatedTaxonomiesAndTerms()
    {
        $target_term = self::factory()->term->create(['taxonomy' => $this->taxonomy]);
        $other_term = self::factory()->term->create(['taxonomy' => $this->taxonomy]);

        update_option('wpseo_taxonomy_meta', [
            $this->taxonomy => [
                $target_term => [
                    'wpseo_title' => 'Old title',
                    'wpseo_desc' => 'Existing desc',
                ],
                $other_term => [
                    'wpseo_title' => 'Other title',
                ],
            ],
            'category' => [
                999 => [
                    'wpseo_title' => 'Category title',
                ],
            ],
        ]);

        $this->invokePrivateStatic(PLGT_Yoast_Term_Handler::class, 'update_yoast_taxonomy_meta', [
            $target_term,
            'wpseo_title',
            'New title',
        ]);

        $meta = get_option('wpseo_taxonomy_meta');

        $this->assertSame('New title', $meta[$this->taxonomy][$target_term]['wpseo_title']);
        $this->assertSame('Existing desc', $meta[$this->taxonomy][$target_term]['wpseo_desc']);
        $this->assertSame('Other title', $meta[$this->taxonomy][$other_term]['wpseo_title']);
        $this->assertSame('Category title', $meta['category'][999]['wpseo_title']);
    }

    private function invokePrivateStatic(string $class, string $method, array $args = [])
    {
        $reflection = new ReflectionMethod($class, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs(null, $args);
    }
}
