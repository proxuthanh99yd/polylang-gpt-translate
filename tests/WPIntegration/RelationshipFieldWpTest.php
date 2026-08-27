<?php

use PLGT\AutoTranslate\ACF\Helpers\Relationship_Helpers;

class RelationshipFieldWpTest extends WP_UnitTestCase
{
    public function testRelationshipFieldLinksToPolylangTranslationWhenRuntimeAvailable()
    {
        if (!function_exists('pll_set_post_language') || !function_exists('pll_save_post_translations')) {
            $this->markTestSkipped('Polylang runtime required for relationship linking E2E');
        }

        $source_post = self::factory()->post->create(['post_title' => 'Source']);
        $target_post = self::factory()->post->create(['post_title' => 'Target']);

        pll_set_post_language($source_post, 'en');
        pll_set_post_language($target_post, 'vi');
        pll_save_post_translations([
            'en' => $source_post,
            'vi' => $target_post,
        ]);

        $result = Relationship_Helpers::handle_relationship_field_linking(
            $source_post,
            ['type' => 'relationship', 'return_format' => 'id'],
            'vi',
            'Related post',
            'WP integration relationship field'
        );

        $this->assertTrue($result['linked']);
        $this->assertSame($target_post, $result['value']);
    }
}
