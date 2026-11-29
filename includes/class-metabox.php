<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pharmacy_EEAT_Metabox {

    public static function init() {
        add_action('add_meta_boxes', array(__CLASS__, 'add_meta_box'));
    }

    public static function add_meta_box() {
        add_meta_box(
            'pharmacy_eeat_quick_tools',
            'دستیار هوش مصنوعی داروخانه (رنک‌مث، محتوا و ویژگی‌ها)',
            array(__CLASS__, 'render_box'),
            array('post', 'page', 'product'),
            'side',
            'high'
        );
    }

    public static function render_box($post) {
        $is_product = ($post->post_type === 'product');
        ?>
        <div class="pharmacy-metabox-content" dir="rtl">
            <?php if ($is_product) : ?>
                <p style="font-size: 13px; color: #166534; font-weight: bold; margin-top: 0;">
                    <span class="dashicons dashicons-cart" style="vertical-align: middle;"></span> دستیار هوشمند محصول ووکامرس:
                </p>

                <div style="margin-bottom: 8px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 8px;">
                    <label for="pharmacy_quick_secondary_keywords" style="font-size: 11.5px; font-weight: bold; display: block; margin-bottom: 4px; color: #166534;">کلمات کلیدی مکمل یا سرفصل‌ها (اختیاری):</label>
                    <input type="text" id="pharmacy_quick_secondary_keywords" placeholder="مثال: قیمت، طریقه مصرف، عوارض، اصل و تقلبی..." style="width: 100%; font-size: 12px; border-radius: 4px;">
                </div>

                <div style="margin-bottom: 8px; background: #f0fdf4; border: 1px solid #86efac; border-right: 3px solid #16a34a; border-radius: 6px; padding: 8px;">
                    <label for="pharmacy_quick_commercial_keywords" style="font-size: 11.5px; font-weight: bold; display: block; margin-bottom: 4px; color: #166534;">🛒 کلمات کلیدی تجاری (اختیاری):</label>
                    <textarea id="pharmacy_quick_commercial_keywords" rows="2" placeholder="مثال: قیمت محصول، خرید، بسته ۳۰ عددی..." style="width: 100%; font-size: 12px; border-radius: 4px;"></textarea>
                </div>

                <div style="margin-bottom: 10px; background: #eff6ff; border: 1px solid #bfdbfe; border-right: 3px solid #2563eb; border-radius: 6px; padding: 8px;">
                    <label for="pharmacy_quick_informational_keywords" style="font-size: 11.5px; font-weight: bold; display: block; margin-bottom: 4px; color: #1e40af;">📚 کلمات کلیدی اطلاعاتی (اختیاری):</label>
                    <textarea id="pharmacy_quick_informational_keywords" rows="2" placeholder="مثال: برای چیست، نحوه مصرف، عوارض، مدت مصرف..." style="width: 100%; font-size: 12px; border-radius: 4px;"></textarea>
                </div>

                <div style="margin-bottom: 10px; background: #fffbeb; border: 1px solid #fde68a; border-right: 3px solid #d97706; border-radius: 6px; padding: 8px;">
                    <label for="pharmacy_quick_focus_pillars" style="font-size: 11.5px; font-weight: bold; display: block; margin-bottom: 4px; color: #92400e;">🎯 محورهای تمرکز محتوا (اختیاری):</label>
                    <textarea id="pharmacy_quick_focus_pillars" rows="3" placeholder="مثال:&#10;۱. تقویت مو (بیوتین، زینک...)&#10;۲. سلامت پوست (کلاژن، هیالورونیک...)&#10;۳. استحکام ناخن&#10;۴. راهنمای خرید و مصرف" style="width: 100%; font-size: 11.5px; border-radius: 4px;"></textarea>
                </div>

                <button type="button" class="button button-primary pharmacy-quick-btn" id="btn-quick-fill-all-product" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; margin-bottom: 8px; text-align: center; background: #00a389; border-color: #008f77;">
                    <span class="dashicons dashicons-superhero" style="vertical-align: middle;"></span> تولید یکجای همه بخش‌ها (توضیحات + ویژگی‌ها + رنک‌مث)
                </button>

                <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-quick-desc-product" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; margin-bottom: 8px; text-align: right;">
                    <span class="dashicons dashicons-editor-alignright" style="vertical-align: middle;"></span> تولید و درج در توضیحات کامل محصول
                </button>

                <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-quick-features-product" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; margin-bottom: 8px; text-align: right;">
                    <span class="dashicons dashicons-editor-ul" style="vertical-align: middle;"></span> تولید و درج در باکس معرفی ویژگی‌های محصول
                </button>

                <div style="margin-bottom: 10px; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 6px; padding: 8px;">
                    <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-quick-copy-prompt" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; text-align: center; border-color: #0284c7; color: #0369a1; margin-bottom: 6px;">
                        <span class="dashicons dashicons-clipboard" style="vertical-align: middle;"></span> کپی پرامپت کامل (بدون API)
                    </button>
                    <div id="pharmacy-quick-manual-box" style="display: none; margin-top: 6px;">
                        <textarea id="pharmacy_quick_manual_output" rows="4" placeholder="خروجی ChatGPT یا Gemini را اینجا بچسبانید..." style="width: 100%; font-size: 11.5px; border-radius: 4px; margin-bottom: 6px;"></textarea>
                        <button type="button" class="button button-primary" id="btn-quick-import-output" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; background: #0284c7; border-color: #0369a1;">
                            تبدیل و درج در محصول و رنک‌مث
                        </button>
                    </div>
                    <a href="#" id="toggle-quick-manual-box" style="display: block; text-align: center; font-size: 11px; color: #0369a1; text-decoration: none;">یا درج دستی خروجی کپی‌شده ▾</a>
                </div>
            <?php endif; ?>

            <p style="font-size: 12.5px; color: #555; margin-bottom: 6px;">ابزارهای سئو و اعتبارسنجی:</p>

            <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-quick-meta-gen" data-post-id="<?php echo esc_attr($post->ID); ?>" style="width: 100%; margin-bottom: 8px; text-align: right;">
                <span class="dashicons dashicons-search" style="vertical-align: middle;"></span> تنظیم متای سئو برای رنک‌مث
            </button>

            <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-insert-reviewer" style="width: 100%; margin-bottom: 8px; text-align: right;">
                <span class="dashicons dashicons-businessman" style="vertical-align: middle;"></span> درج باکس تایید داروساز
            </button>

            <button type="button" class="button button-secondary pharmacy-quick-btn" id="btn-insert-disclaimer" style="width: 100%; text-align: right;">
                <span class="dashicons dashicons-warning" style="vertical-align: middle;"></span> درج باکس سلب مسئولیت
            </button>

            <div id="pharmacy-quick-status" style="margin-top: 10px; font-size: 12px; display: none;"></div>
        </div>
        <?php
    }
}
