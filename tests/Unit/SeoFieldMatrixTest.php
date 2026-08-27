<?php

use PHPUnit\Framework\TestCase;

if (!class_exists('RankMath')) {
    class RankMath
    {
    }
}

if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key = '', $single = false)
    {
        return $GLOBALS['plgt_test_post_meta'][$post_id][$key] ?? '';
    }
}

if (!function_exists('get_term_meta')) {
    function get_term_meta($term_id, $key = '', $single = false)
    {
        return $GLOBALS['plgt_test_term_meta'][$term_id][$key] ?? '';
    }
}

class SeoFieldMatrixTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['plgt_test_post_meta'], $GLOBALS['plgt_test_term_meta']);
    }

    public function testRankMathPostFieldsCollectConfiguredSeoMetaOnly()
    {
        $GLOBALS['plgt_test_post_meta'] = [
            10 => [
                'rank_math_title' => 'Title',
                'rank_math_description' => 'Description',
                'rank_math_focus_keyword' => '',
                'rank_math_canonical_url' => 'https://example.com/source',
                'rank_math_facebook_image' => 'https://example.com/image.jpg',
                'unrelated_meta' => 'ignored',
            ],
        ];

        $fields = PLGT_RankMath_Integration::get_rankmath_post_fields(10);

        $this->assertSame([
            'rank_math_title' => 'Title',
            'rank_math_description' => 'Description',
            'rank_math_canonical_url' => 'https://example.com/source',
            'rank_math_facebook_image' => 'https://example.com/image.jpg',
        ], $fields);
    }

    public function testRankMathTermFieldsCollectConfiguredSeoMetaOnly()
    {
        $GLOBALS['plgt_test_term_meta'] = [
            20 => [
                'rank_math_title' => 'Term title',
                'rank_math_description' => 'Term description',
                'rank_math_robots' => 'noindex',
                'rank_math_twitter_image' => 'https://example.com/twitter.jpg',
                'unrelated_meta' => 'ignored',
            ],
        ];

        $fields = PLGT_RankMath_Integration::get_rankmath_term_fields(20);

        $this->assertSame([
            'rank_math_title' => 'Term title',
            'rank_math_description' => 'Term description',
            'rank_math_robots' => 'noindex',
            'rank_math_twitter_image' => 'https://example.com/twitter.jpg',
        ], $fields);
    }

    public function testRankMathDefaultTranslationSettingsEnableContentAndSocialFields()
    {
        $this->assertSame([
            'enable_rankmath_translation' => 0,
            'translate_title' => 1,
            'translate_description' => 1,
            'translate_focus_keyword' => 1,
            'translate_social_media' => 1,
        ], PLGT_RankMath_Integration::get_rankmath_translation_settings());
    }

    public function testYoastPostMatrixTranslatesContentFieldsAndCopiesUrlRobotsAndImages()
    {
        $settings = [
            'translate_title' => 1,
            'translate_description' => 1,
            'translate_focus_keyword' => 1,
            'translate_social_media' => 1,
            'translate_breadcrumb' => 1,
        ];

        $translatable = $this->invokePrivateStatic(PLGT_Yoast_Post_Handler::class, 'get_translatable_fields', [$settings]);
        $copy = $this->invokePrivateStatic(PLGT_Yoast_Post_Handler::class, 'get_copy_fields');

        $this->assertSame([
            '_yoast_wpseo_title',
            '_yoast_wpseo_metadesc',
            '_yoast_wpseo_focuskw',
            '_yoast_wpseo_opengraph-title',
            '_yoast_wpseo_opengraph-description',
            '_yoast_wpseo_twitter-title',
            '_yoast_wpseo_twitter-description',
            '_yoast_wpseo_bctitle',
        ], $translatable);

        $this->assertSame([
            '_yoast_wpseo_canonical',
            '_yoast_wpseo_meta-robots-noindex',
            '_yoast_wpseo_meta-robots-nofollow',
            '_yoast_wpseo_opengraph-image',
            '_yoast_wpseo_opengraph-image-id',
            '_yoast_wpseo_twitter-image',
            '_yoast_wpseo_twitter-image-id',
        ], $copy);
    }

    public function testYoastTermMatrixUsesOptionArrayKeys()
    {
        $settings = [
            'translate_title' => 1,
            'translate_description' => 1,
            'translate_focus_keyword' => 1,
            'translate_social_media' => 1,
            'translate_breadcrumb' => 1,
        ];

        $translatable = $this->invokePrivateStatic(PLGT_Yoast_Term_Handler::class, 'get_translatable_fields', [$settings]);
        $copy = $this->invokePrivateStatic(PLGT_Yoast_Term_Handler::class, 'get_copy_fields');

        $this->assertSame([
            'wpseo_title',
            'wpseo_desc',
            'wpseo_focuskw',
            'wpseo_opengraph-title',
            'wpseo_opengraph-description',
            'wpseo_twitter-title',
            'wpseo_twitter-description',
            'wpseo_bctitle',
        ], $translatable);

        $this->assertSame([
            'wpseo_canonical',
            'wpseo_noindex',
            'wpseo_nofollow',
            'wpseo_opengraph-image',
            'wpseo_opengraph-image-id',
            'wpseo_twitter-image',
            'wpseo_twitter-image-id',
        ], $copy);
    }

    public function testYoastBaseMapsInternalPostKeysToTermOptionKeys()
    {
        $cases = [
            '_yoast_wpseo_title' => 'wpseo_title',
            '_yoast_wpseo_metadesc' => 'wpseo_desc',
            '_yoast_wpseo_bctitle' => 'wpseo_bctitle',
            '_yoast_wpseo_focuskw' => 'wpseo_focuskw',
            '_yoast_wpseo_opengraph-title' => 'wpseo_opengraph-title',
            '_yoast_wpseo_twitter-image-id' => 'wpseo_twitter-image-id',
            '_yoast_wpseo_canonical' => 'wpseo_canonical',
            '_yoast_wpseo_meta-robots-noindex' => 'wpseo_noindex',
            '_yoast_wpseo_meta-robots-nofollow' => 'wpseo_nofollow',
            '_yoast_wpseo_meta-robots-adv' => 'wpseo_meta-robots-adv',
            'wpseo_title' => 'wpseo_title',
            'unknown_key' => 'unknown_key',
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame(
                $expected,
                $this->invokePrivateStatic(PLGT_Yoast_Integration_Base::class, 'map_to_yoast_field_key', [$input])
            );
        }
    }

    public function testYoastSettingsCanDisableSpecificTranslateGroups()
    {
        $settings = [
            'translate_title' => 1,
            'translate_description' => 0,
            'translate_focus_keyword' => 0,
            'translate_social_media' => 0,
            'translate_breadcrumb' => 1,
        ];

        $translatable = $this->invokePrivateStatic(PLGT_Yoast_Post_Handler::class, 'get_translatable_fields', [$settings]);

        $this->assertSame([
            '_yoast_wpseo_title',
            '_yoast_wpseo_bctitle',
        ], $translatable);
    }

    private function invokePrivateStatic(string $class, string $method, array $args = [])
    {
        $reflection = new ReflectionMethod($class, $method);

        return $reflection->invokeArgs(null, $args);
    }
}
