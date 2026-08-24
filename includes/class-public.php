<?php
if (!defined('ABSPATH')) exit;

class PLGT_Public
{
    public function init_hooks()
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Nạp asset front-end.
     *
     * assets/css/public.css và assets/js/public.js hiện đang rỗng (plugin chưa có
     * tính năng front-end). Bỏ qua file rỗng để không tốn request thừa trên mọi
     * pageload; khi file có nội dung thì tự động được enqueue, không cần sửa lại đây.
     */
    public function enqueue_assets()
    {
        if ($this->has_content('assets/css/public.css')) {
            wp_enqueue_style('plgt-public-css', PLGT_URL . 'assets/css/public.css', [], PLGT_VERSION);
        }

        if ($this->has_content('assets/js/public.js')) {
            wp_enqueue_script('plgt-public-js', PLGT_URL . 'assets/js/public.js', [], PLGT_VERSION, true);
        }
    }

    /**
     * @param string $relative_path Đường dẫn tương đối so với thư mục plugin.
     */
    private function has_content($relative_path)
    {
        $path = PLGT_PATH . $relative_path;

        return file_exists($path) && filesize($path) > 0;
    }
}
