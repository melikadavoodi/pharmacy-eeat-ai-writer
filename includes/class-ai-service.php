<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pharmacy_EEAT_AI_Service {

    public static function generate_content($params) {
        $api_provider = get_option('pharmacy_ai_provider', 'openrouter');
        $api_key      = get_option('pharmacy_ai_api_key', '');
        $model        = !empty($params['model']) ? sanitize_text_field($params['model']) : get_option('pharmacy_ai_model', 'google/gemini-2.5-flash');
        $proxy_base   = get_option('pharmacy_ai_api_proxy', '');

        if (empty($api_key)) {
            return new WP_Error('missing_key', 'کلید API در تنظیمات افزونه ثبت نشده است. لطفاً ابتدا به منوی "تنظیمات و E-E-A-T" بروید.');
        }

        $content_type    = isset($params['content_type']) ? sanitize_text_field($params['content_type']) : 'blog_post';
        $mode            = isset($params['mode']) ? sanitize_text_field($params['mode']) : 'topic';
        $topic           = isset($params['topic']) ? sanitize_text_field($params['topic']) : '';
        $source_urls     = isset($params['source_urls']) ? (array) $params['source_urls'] : array();
        $source_text     = isset($params['source_text']) ? sanitize_textarea_field($params['source_text']) : '';
        $focus_keyword          = isset($params['focus_keyword']) ? sanitize_text_field($params['focus_keyword']) : '';
        $secondary_keywords     = isset($params['secondary_keywords']) ? sanitize_textarea_field($params['secondary_keywords']) : '';
        $commercial_keywords    = isset($params['commercial_keywords']) ? sanitize_textarea_field($params['commercial_keywords']) : '';
        $informational_keywords = isset($params['informational_keywords']) ? sanitize_textarea_field($params['informational_keywords']) : '';
        $focus_pillars          = isset($params['focus_pillars']) ? sanitize_textarea_field($params['focus_pillars']) : '';
        $word_count      = isset($params['word_count']) ? intval($params['word_count']) : 1500;
        $raw_tone        = $params['tone'] ?? 'medical_consultant';
        $tone            = is_array($raw_tone) ? array_map('sanitize_text_field', $raw_tone) : sanitize_text_field($raw_tone);
        $brand_pov       = isset($params['brand_pov']) ? sanitize_text_field($params['brand_pov']) : 'first_plural';
        $reading_level        = isset($params['reading_level']) ? sanitize_text_field($params['reading_level']) : 'general';
        $seo_strategy         = isset($params['seo_strategy']) ? sanitize_text_field($params['seo_strategy']) : 'geo_ai_search';
        $brand_image_strategy = isset($params['brand_image_strategy']) ? sanitize_text_field($params['brand_image_strategy']) : 'beyond_product_holistic';
        $ground_truth         = isset($params['ground_truth']) ? sanitize_textarea_field($params['ground_truth']) : '';
        $product_image_b64    = isset($params['product_image_b64']) ? $params['product_image_b64'] : '';
        $target_audience      = isset($params['target_audience']) ? sanitize_text_field($params['target_audience']) : 'general';
        $temperature          = isset($params['temperature']) ? floatval($params['temperature']) : 0.7;
        if ($temperature < 0.1 || $temperature > 1.0) {
            $temperature = 0.7;
        }

        $reviewer_name  = get_option('pharmacy_ai_reviewer_name', 'دکتر داروساز');
        $reviewer_code  = get_option('pharmacy_ai_reviewer_code', '۱۲۳۴۵');
        $disclaimer_txt = get_option('pharmacy_ai_disclaimer', 'اطلاعات ارائه‌شده در این مقاله صرفاً جنبه آموزشی و اطلاع‌رسانی دارد و نباید جایگزین توصیه، تشخیص یا درمان پزشک متخصص و داروساز شود. قبل از مصرف یا تغییر دوز هرگونه دارو حتماً با پزشک یا داروساز مشورت نمایید.');

        // Multi-Source fetching
        $fetched_sources_text = '';
        $clean_urls = array();
        if ($mode === 'multi_url' && !empty($source_urls)) {
            foreach ($source_urls as $idx => $raw_url) {
                $raw_url = esc_url_raw(trim($raw_url));
                if (!empty($raw_url)) {
                    $clean_urls[] = $raw_url;
                    $fetched = self::fetch_url_content($raw_url);
                    if (!is_wp_error($fetched) && !empty($fetched)) {
                        $fetched_sources_text .= "\n--- منبع شماره " . ($idx + 1) . " ({$raw_url}) ---\n" . $fetched . "\n";
                    }
                }
            }
        } elseif ($mode === 'translate' && !empty($source_text)) {
            $fetched_sources_text = $source_text;
        }

        $system_instruction = self::build_system_prompt($content_type, $tone, $brand_pov, $reading_level, $seo_strategy, $brand_image_strategy, $ground_truth, $product_image_b64, $reviewer_name, $reviewer_code, $disclaimer_txt, $secondary_keywords, $commercial_keywords, $informational_keywords);
        $user_prompt        = self::build_user_prompt($content_type, $mode, $topic, $focus_keyword, $secondary_keywords, $word_count, $target_audience, $tone, $seo_strategy, $brand_image_strategy, $ground_truth, $product_image_b64, $fetched_sources_text, $clean_urls, $commercial_keywords, $informational_keywords, $focus_pillars);

        $max_tokens = 4200;
        if ($word_count <= 600) {
            $max_tokens = 3200;
        } elseif ($word_count <= 1000) {
            $max_tokens = 4200;
        } elseif ($word_count <= 1600) {
            $max_tokens = 5000;
        } else {
            $max_tokens = 6000;
        }

        if ($api_provider === 'openrouter') {
            return self::call_openrouter($api_key, $model, $system_instruction, $user_prompt, $proxy_base, $product_image_b64, $temperature, $max_tokens);
        } elseif ($api_provider === 'gemini') {
            return self::call_gemini($api_key, $model, $system_instruction, $user_prompt, $proxy_base, $product_image_b64, $temperature, $max_tokens);
        } else {
            return self::call_openai($api_key, $model, $system_instruction, $user_prompt, $proxy_base, $temperature, $max_tokens);
        }
    }

    public static function build_full_prompt_for_manual($params) {
        $content_type           = isset($params['content_type']) ? sanitize_text_field($params['content_type']) : 'blog_post';
        $mode                   = isset($params['mode']) ? sanitize_text_field($params['mode']) : 'topic';
        $topic                  = isset($params['topic']) ? sanitize_text_field($params['topic']) : '';
        $source_text            = isset($params['source_text']) ? sanitize_textarea_field($params['source_text']) : '';
        $focus_keyword          = isset($params['focus_keyword']) ? sanitize_text_field($params['focus_keyword']) : '';
        $secondary_keywords     = isset($params['secondary_keywords']) ? sanitize_textarea_field($params['secondary_keywords']) : '';
        $commercial_keywords    = isset($params['commercial_keywords']) ? sanitize_textarea_field($params['commercial_keywords']) : '';
        $informational_keywords = isset($params['informational_keywords']) ? sanitize_textarea_field($params['informational_keywords']) : '';
        $focus_pillars          = isset($params['focus_pillars']) ? sanitize_textarea_field($params['focus_pillars']) : '';
        $word_count             = isset($params['word_count']) ? intval($params['word_count']) : 1200;
        $raw_tone               = isset($params['tone']) ? $params['tone'] : 'medical_consultant';
        $tone                   = is_array($raw_tone) ? array_map('sanitize_text_field', $raw_tone) : sanitize_text_field($raw_tone);
        $brand_pov              = isset($params['brand_pov']) ? sanitize_text_field($params['brand_pov']) : 'first_plural';
        $reading_level          = isset($params['reading_level']) ? sanitize_text_field($params['reading_level']) : 'general';
        $seo_strategy           = isset($params['seo_strategy']) ? sanitize_text_field($params['seo_strategy']) : 'geo_ai_search';
        $brand_image_strategy   = isset($params['brand_image_strategy']) ? sanitize_text_field($params['brand_image_strategy']) : 'beyond_product_holistic';
        $ground_truth           = isset($params['ground_truth']) ? sanitize_textarea_field($params['ground_truth']) : '';
        $target_audience        = isset($params['target_audience']) ? sanitize_text_field($params['target_audience']) : 'general';

        $reviewer_name  = get_option('pharmacy_ai_reviewer_name', 'دکتر داروساز');
        $reviewer_code  = get_option('pharmacy_ai_reviewer_code', '۱۲۳۴۵');
        $disclaimer_txt = get_option('pharmacy_ai_disclaimer', 'اطلاعات ارائه‌شده در این مقاله صرفاً جنبه آموزشی و اطلاع‌رسانی دارد و نباید جایگزین توصیه، تشخیص یا درمان پزشک متخصص و داروساز شود.');

        $fetched_sources_text = ($mode === 'translate' && !empty($source_text)) ? $source_text : '';

        $system_instruction = self::build_system_prompt($content_type, $tone, $brand_pov, $reading_level, $seo_strategy, $brand_image_strategy, $ground_truth, '', $reviewer_name, $reviewer_code, $disclaimer_txt, $secondary_keywords, $commercial_keywords, $informational_keywords);
        $user_prompt        = self::build_user_prompt($content_type, $mode, $topic, $focus_keyword, $secondary_keywords, $word_count, $target_audience, $tone, $seo_strategy, $brand_image_strategy, $ground_truth, '', $fetched_sources_text, array(), $commercial_keywords, $informational_keywords, $focus_pillars);

        $format_note = "\n\nنکته بسیار مهم برای خروجی در چت:\nکل خروجی JSON را حتماً داخل یک بلوک کد ```json قرار بده تا دکمه کپی داشته باشد. مقدار فیلد \"content\" حتماً باید دارای تگ‌های کامل و استاندارد HTML (شامل <h2>، <h3>، <p>، <ul>، <li> و <table> برای جدول ترکیبات) باشد و هیچ‌وقت به صورت متن ساده بدون تگ نوشته نشود.";

        return $system_instruction . "\n\n====================\nدستورالعمل اجرا:\n" . $user_prompt . $format_note;
    }

    public static function parse_manual_output($raw_text, $fallback_title = '') {
        $parsed = self::parse_json_result($raw_text);
        if (!is_wp_error($parsed) && is_array($parsed) && !empty($parsed['content'])) {
            $parsed['content'] = self::ensure_rich_html($parsed['content']);
            return $parsed;
        }

        // If user pasted Markdown or plain HTML/text from ChatGPT/Gemini instead of JSON
        $trimmed = trim((string) $raw_text);
        if (empty($trimmed)) {
            return new WP_Error('empty_result', 'متنی برای تبدیل وارد نشده است.');
        }

        $html_content = self::ensure_rich_html($trimmed);

        return array(
            'title'                   => $fallback_title,
            'rank_math_title'         => $fallback_title,
            'rank_math_description'   => mb_substr(wp_strip_all_tags($html_content), 0, 155),
            'rank_math_focus_keyword' => $fallback_title,
            'short_description'       => wpautop(mb_substr(wp_strip_all_tags($html_content), 0, 320)),
            'excerpt'                 => mb_substr(wp_strip_all_tags($html_content), 0, 200),
            'content'                 => $html_content,
        );
    }

    private static function ensure_rich_html($text) {
        $text = trim((string) $text);
        if (preg_match('/<(h[1-6]|p|table|ul|ol|div)\b/i', $text)) {
            return $text;
        }

        // Convert Markdown headings, bold, lists, and pipe tables into clean HTML
        $lines = preg_split("/\r\n|\n|\r/", $text);
        $out = array();
        $in_list = false;
        $in_table = false;
        $table_header_done = false;

        foreach ($lines as $line) {
            $trim = trim($line);

            if ($trim === '') {
                if ($in_list) { $out[] = '</ul>'; $in_list = false; }
                if ($in_table) { $out[] = '</tbody></table>'; $in_table = false; $table_header_done = false; }
                continue;
            }

            // Markdown table row
            if (strpos($trim, '|') === 0 && substr_count($trim, '|') >= 2) {
                if ($in_list) { $out[] = '</ul>'; $in_list = false; }
                // Skip separator row like |---|---|
                if (preg_match('/^\|[\s\-:|]+\|$/', $trim)) {
                    continue;
                }
                $cells = array_map('trim', explode('|', trim($trim, '|')));
                if (!$in_table) {
                    $out[] = '<table class="pharmacy-ingredients-table" style="width:100%;border-collapse:collapse;margin:16px 0;"><thead><tr>';
                    foreach ($cells as $c) {
                        $out[] = '<th style="border:1px solid #cbd5e1;padding:8px;background:#f1f5f9;">' . esc_html($c) . '</th>';
                    }
                    $out[] = '</tr></thead><tbody>';
                    $in_table = true;
                    $table_header_done = true;
                } else {
                    $out[] = '<tr>';
                    foreach ($cells as $c) {
                        $out[] = '<td style="border:1px solid #cbd5e1;padding:8px;">' . esc_html($c) . '</td>';
                    }
                    $out[] = '</tr>';
                }
                continue;
            }

            if ($in_table) {
                $out[] = '</tbody></table>';
                $in_table = false;
                $table_header_done = false;
            }

            // Headings
            if (preg_match('/^(#{1,4})\s+(.+)$/', $trim, $m)) {
                if ($in_list) { $out[] = '</ul>'; $in_list = false; }
                $lvl = min(4, max(2, strlen($m[1])));
                $out[] = "<h{$lvl}>" . preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $m[2]) . "</h{$lvl}>";
                continue;
            }

            // Bullet lists
            if (preg_match('/^[-*•]\s+(.+)$/', $trim, $m)) {
                if (!$in_list) {
                    $out[] = '<ul>';
                    $in_list = true;
                }
                $item = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $m[1]);
                $out[] = '<li>' . $item . '</li>';
                continue;
            }

            if ($in_list) {
                $out[] = '</ul>';
                $in_list = false;
            }

            $para = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $trim);
            $out[] = '<p>' . $para . '</p>';
        }

        if ($in_list) { $out[] = '</ul>'; }
        if ($in_table) { $out[] = '</tbody></table>'; }

        return implode("\n", $out);
    }

    public static function chat_message($messages) {
        $api_provider = get_option('pharmacy_ai_provider', 'openrouter');
        $api_key      = get_option('pharmacy_ai_api_key', '');
        $model        = get_option('pharmacy_ai_model', 'google/gemini-2.5-flash');
        $proxy_base   = get_option('pharmacy_ai_api_proxy', '');

        if (empty($api_key)) {
            return new WP_Error('missing_key', 'کلید API تنظیم نشده است.');
        }

        $system_prompt = "شما 'رنک‌بات داروساز (PharmaBot)' هستید؛ یک دستیار هوشمند و متخصص ارشد داروسازی بالینی، فارماکولوژی، کپی‌رایتینگ سلامت و سئو پزشکی مدرن مطابق با استانداردهای گوگل E-E-A-T، GEO و تکنیک‌های تبدیل فروش (CRO).
وظیفه شما:
۱. کمک به کارشناس محتوا و دکتر داروساز در کشف جدیدترین مراجع علمی بین‌المللی (PubMed, Mayo Clinic, WebMD, FDA, Drugs.com, MedlinePlus).
۲. تحلیل علمی تداخلات دارویی، منع مصرف، دوزهای مجاز و مقایسه برندهای مکمل‌های دارویی موجود در بازار ایران.
۳. پیشنهاد زاویه دید جذاب، استراتژی لینک‌سازی داخلی و پاسخ به ابهامات خریداران داروها.
۴. زبان شما فارسی روان، فاخر، با رعایت دقیق نیم‌فاصله‌ها و بدون کلمات ترجمه‌ای رباتیک است.";

        if ($api_provider === 'openrouter') {
            return self::call_openrouter_chat($api_key, $model, $system_prompt, $messages, $proxy_base);
        } elseif ($api_provider === 'gemini') {
            return self::call_gemini_chat($api_key, $model, $system_prompt, $messages, $proxy_base);
        } else {
            return self::call_openai_chat($api_key, $model, $system_prompt, $messages, $proxy_base);
        }
    }

    private static function fetch_url_content($url) {
        $response = wp_remote_get($url, array(
            'timeout'    => 25,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ));

        if (is_wp_error($response)) {
            return '';
        }

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            return '';
        }

        $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $body);
        $clean = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $clean);
        $clean = strip_tags($clean);
        $clean = preg_replace('/\s+/', ' ', $clean);
        return mb_substr(trim($clean), 0, 10000);
    }

    private static function build_system_prompt($content_type, $tone, $brand_pov, $reading_level, $seo_strategy, $brand_image_strategy, $ground_truth, $product_image_b64, $reviewer_name, $reviewer_code, $disclaimer_txt, $secondary_keywords = '', $commercial_keywords = '', $informational_keywords = '') {
        $tones_desc = array(
            'medical_consultant'   => 'مشاوره‌ای، دلسوزانه و امین داروخانه‌ای (همانند گفت‌وگوی صمیمانه، گرم و اطمینان‌بخش دکتر داروساز پشت پیشخوان با بیمار)',
            'clinical_evidence'    => 'بسیار علمی، بالینی، آکادمیک و متکی بر کارآزمایی‌های بالینی رسمی بدون مبالغه (Evidence-Based Medicine)',
            'commercial_buyer'     => 'ترغیب‌کننده و راهنمای خرید هوشمندانه با تاکید بر ارزش خرید، اصالت کالا و تخفیف‌ها (Conversion CRO & AIDA)',
            'beauty_aesthetic'     => 'زیبایی، لوکس، لطیف، امیدبخش و درماتولوژیک (مخصوص پوست، مو، کلاژن، جوانسازی و محصولات مراقبتی)',
            'athletic_performance' => 'ورزشی، پرانرژی، انگیزشی و صریح (مخصوص مکمل‌های بدنسازی، آمینواسیدها، انرژی، توان و ریکاوری)',
            'gentle_family'        => 'بسیار ملایم، آرامش‌بخش، محتاط و ایمن (مخصوص مکمل‌های بارداری، نوزادان، کودکان و سالمندان)',
            'simple_public'        => 'بسیار ساده، عامه‌فهم، روان و داستان‌محور بدون هیچ اصطلاح گیج‌کننده پزشکی',
            'authoritative_leader' => 'مقتدر، قاطع، پرچمدار و پیشرو در صنعت داروسازی ایران با اعتمادبه‌نفس حداکثری'
        );

        // Support for Multi-Tone / Hybrid Brand Voice
        $selected_tones = is_array($tone) ? $tone : array_filter(array_map('trim', explode(',', (string)$tone)));
        if (empty($selected_tones)) {
            $selected_tones = array('medical_consultant');
        }

        $tones_text_arr = array();
        foreach ($selected_tones as $t_key) {
            if (isset($tones_desc[$t_key])) {
                $tones_text_arr[] = $tones_desc[$t_key];
            }
        }
        if (count($tones_text_arr) > 1) {
            $selected_tone_desc = "لحن ترکیبی و چندگانه برند (Hybrid Brand Voice): لطفاً متن را با تلفیقی هماهنگ، طبیعی و هنرمندانه از این لحن‌ها بنویسید به طوری که ویژگی‌های هر دو لحن در متن حس شود:\n- " . implode("\n- همچنین: ", $tones_text_arr);
        } else {
            $selected_tone_desc = !empty($tones_text_arr) ? $tones_text_arr[0] : $tones_desc['medical_consultant'];
        }

        // Brand Point of View (POV)
        $pov_desc = array(
            'first_plural'   => 'اول‌شخص جمع: از طرف تیم علمی داروخانه دکتر دارابی صحبت کنید (مثال: «ما در داروخانه آنلاین دکتر دارابی همواره توصیه می‌کنیم...» یا «تیم داروسازان ما...»)',
            'first_singular' => 'اول‌شخص مفرد: با لحن مستقیم دکتر داروساز به عنوان مشاور اختصاصی بیمار بنویسید (مثال: «من به عنوان دکتر داروساز به شما پیشنهاد می‌کنم...»)',
            'third_neutral'  => 'سوم‌شخص بی‌طرف و دانای کل: لحن تحلیلی، بی‌طرف و علمی بدون ضمیر شخصی (مثال: «بررسی‌ها نشان می‌دهد این مکمل...»)'
        );
        $selected_pov_desc = $pov_desc[$brand_pov] ?? $pov_desc['first_plural'];

        // Reading / Expertise Level
        $level_desc = array(
            'general'             => 'عمومی و کاربردی: تمام مفاهیم علمی را به ساده‌ترین زبان ممکن و بدون نیاز به دانش قبلی توضیح دهید.',
            'semi_specialist'     => 'نیمه‌تخصصی: نام ترکیبات و مکانیزم‌های دارویی را با توضیح ساده فارسی در پرانتز بیاورید تا هم برای افراد آگاه و هم عموم مفید باشد.',
            'clinical_specialist' => 'تخصصی بالینی و فارماکولوژیک: متنی عمیق با اصطلاحات دقیق پزشکی مناسب کادر درمان و بیماران پیگیر.'
        );
        $selected_level_desc = $level_desc[$reading_level] ?? $level_desc['general'];

        // Kotler Brand Image Matrix & Uncopyable Differentiation (v3.5.0)
        $brand_image_map = array(
            'beyond_product_holistic' => "دکترین فراتر از محصول و ارزش جامع (Beyond the Product - ارزش غیرقابل تقلید):
- چون این محصول در تمام داروخانه‌های کشور موجود است، بازتولید بروشور بی‌ارزش است. محتوای شما باید یک 'پروتکل ۳۶۰ درجه سبک زندگی و سلامت' باشد که هیچ رقیبی قادر به کپی‌برداری از آن نباشد.
- الزامات:
  ۱. بیولوژی و سینرژی جذب (Nutritional Synergy & Chronobiology): چه مواد غذایی جذب این دارو را چند برابر می‌کنند و چه چیزهایی اثر آن را خنثی می‌کنند؟ بهترین ساعت بیولوژیک مصرف در شبانه‌روز کدام است؟
  ۲. عادات تغذیه‌ای و تمرینات مکمل همراه برای دستیابی به حداکثر بازدهی بالینی.
  ۳. انتظارات واقع‌بینانه و پایش تدریجی پاسخ بدن: بدون تعیین بازه زمانی قطعی و اثبات‌نشده برای کل فرمول (مگر در صورت وجود مطالعه بالینی اختصاصی روی همان محصول)، توضیح دهید ارزیابی پاسخ بدن نیازمند تداوم مصرف و توجه به تفاوت‌های فردی است.
  ۴. کادر تمایز بالینی: درون 'content' حتماً یک کادر برجسته با کلاس 'pharmacy-brand-differentiator' قرار دهید با عنوان «پروتکل جذب حداکثری و ارزش اختصاصی داروخانه دکتر دارابی».",

            'functional_safety' => "تصویر عملکردی و اصالت بالینی (Functional & Clinical Trust):
- تمرکز بر رفع دغدغه اصالت دارو در بازار ایران: اصالت ۱۰۰٪ کالا، شرایط استاندارد نگهداری در دمای کنترل‌شده انبار دارویی، برچسب رهگیری و کنترل اصالت غذا و دارو (TTAC).
- تشریح دقیق فارماکوکینتیک، عدم ایجاد سمیت دارویی، تضمین عاری بودن از ناخالصی و تطبیق با استانداردهای دارونامه (USP/BP).
- درون 'content' یک کادر 'pharmacy-brand-differentiator' با عنوان «ضمانت اصالت و سلامت بیولوژیک داروخانه دکتر دارابی» درج شود.",

            'emotional_wellbeing' => "تصویر احساسی و آرامش‌بخش (Emotional Wellbeing & Empathy):
- بر پایه اصل اسکات کوک: «یک برند آن چیزی نیست که ما به مشتری می‌گوییم؛ بلکه آن چیزی است که مشتریان به یکدیگر می‌گویند.»
- تبدیل حس اضطراب بیماری یا پیری به احساس امنیت، آرامش، کرامت انسانی، امید واقعی و مراقبت دلسوزانه.
- مخاطب باید حس کند مشاور داروساز امین و مهربانی در کنار او نشسته و دغدغه‌های روحی‌اش را درک می‌کند.
- درون 'content' یک کادر 'pharmacy-brand-differentiator' با عنوان «پیام امید و مراقبت تیم داروسازی دکتر دارابی» درج شود.",

            'personal_smart_choice' => "تصویر هویت شخصی و سبک زندگی آگاهانه (Personal Identity & Smart Choice):
- ارتقای هویت فردی: انتخاب این محصول از داروخانه دکتر دارابی نشانه درایت، سواد سلامت و خودمراقبتی هوشمندانه خریدار است.
- درون 'content' یک کادر 'pharmacy-brand-differentiator' با عنوان «انتخاب هوشمندانه برای سلامت اصیل» درج شود.",

            'user_lifestyle_story' => "تصویر سناریوی کاربر واقعی (User Persona & Real-Life Context):
- ترسیم داستان روزمره افرادی که با این چالش مواجه‌اند (مادر پرمشغله، کارمند دچار خستگی مزمن، ورزشکار، سالمند باانگیزه).
- نشان دادن اینکه این محصول چگونه گلوگاه‌های زندگی روزمره را حل می‌کند.
- درون 'content' یک کادر 'pharmacy-brand-differentiator' با عنوان «تجربه واقعی بهبود کیفیت زندگی» درج شود.",

            'social_prestige' => "تصویر اجتماعی و نمادین (Social Prestige & Health Leadership):
- ارتقای جایگاه اجتماعی و پرستیژ فرد در انتخاب استاندارد اصیل جهانی GMP اروپا و نماد سرآمدی و رهبری در سلامت فردی.
- درون 'content' یک کادر 'pharmacy-brand-differentiator' با عنوان «استاندارد برتر و جایگاه سلامت پایدار» درج شود."
        );
        $selected_brand_image_instruction = $brand_image_map[$brand_image_strategy] ?? $brand_image_map['beyond_product_holistic'];

        // SEO & Copywriting Strategy Directives
        $strategy_instructions = '';
        if ($seo_strategy === 'geo_ai_search') {
            $strategy_instructions = "استراتژی ویژه سئو: بهینه‌سازی موتورهای هوش مصنوعی (GEO - Generative Engine Optimization & AI Overviews).
- شروع مستقیم پاراگراف اول با یک تعریف صریح و جامع از موجودیت (Entity Definition) به گونه‌ای که پاسخ خلاصه گوگل و پرپلکسیتی دقیقاً از این پاراگراف استخراج شود.
- ایجاد یک کادر جمع‌بندی نکات کلیدی (Key Takeaways) در ابتدای متن با کلاس 'pharmacy-takeaways-box'.
- طراحی جدول مقایسه‌ای شفاف (HTML Table) و لیست‌های نشانه‌دار فشرده برای موتورهای مولد پاسخ.
- گنجاندن حداقل ۳ سوال و پاسخ رایج (FAQ) در انتهای متن با نگارش مستقیم و صریح.";
        } elseif ($seo_strategy === 'cro_conversion') {
            $strategy_instructions = "استراتژی ویژه کپی‌رایتینگ: افزایش نرخ تبدیل و روانشناسی فروش سلامت (CRO & Marketing Copywriting - AIDA/PAS).
- استفاده از فرمول مشکل > تشدید درد بیمار > راه‌حل علمی (PAS Formula).
- تبدیل ویژگی‌های تخصصی و شیمیایی ترکیبات به منافع ملموس روزمره بیمار (Feature-to-Benefit Transformation).
- رفع تردیدها و دغدغه‌های ذهنی خریدار دارو و مکمل (تضمین اصالت کالا، تاریخ انقضای معتبر، مشاوره داروساز، مجوز سازمان غذا و دارو / IRC).
- دعوت به اقدام (CTA) هوشمندانه، حرفه‌ای و اطمینان‌بخش در انتهای متن.";
        } else {
            $strategy_instructions = "استراتژی ویژه پزشکی: مقاله آسمان‌خراش بالینی و مرجعیت حداکثری E-E-A-T (Deep Clinical Authority).
- پوشش عمیق فارماکوکینتیک، مکانیسم عمل سلولی، گروه‌های پرخطر (بارداری، شیردهی، سالمندان، اطفال)، تداخلات فارماکولوژیک و فارماکودینامیک.
- بررسی دوزهای درمانی و علائم مسمومیت دارویی.
- استناد دقیق به رفرنس‌های تراز اول دنیا با ساختار آکادمیک و غنی.";
        }

        // Content Type Instructions
        $type_instructions = '';
        if ($content_type === 'product') {
            $type_instructions = "نوع سند: صفحه محصول دارویی/مکمل فروشگاه ووکامرس (WooCommerce Product Page) - حجم بهینه: حدود ۹۰۰ تا ۱۳۰۰ کلمه خوش‌خوان، متمرکز، بدون پرگویی، با قدرت تصمیم‌سازی و تبدیل بالا (CRO) و سئوی E-E-A-T.

*** اصل بنیادین صفحه محصول (کمک به تصمیم خریدار، نه صرفاً توضیح ترکیبات) ***:
- هدف اصلی متن این نیست که فقط ترکیبات محصول را فهرست یا تشریح کند؛ مهم‌ترین وظیفه متن این است که به کاربر کمک کند تصمیم بگیرد **آیا این محصول برای نیاز خاص او انتخاب مناسبی است یا خیر**.
- از جملات عمومی و قابل‌تعمیم به هر مکملی (مانند «یک مکمل تخصصی فرموله‌شده با ترکیبات مؤثر برای سلامت پوست و مفاصل است») اکیداً پرهیز کنید.
- **تشخیص صحیح کاربرد اصلی (Primary Indication Axis)**: بر اساس هویت واقعی و کاربرد اصلی محصول، محور اصلی کل صفحه را روی اندیکاسیون اصلی آن بگذارید (مثلاً اگر مکمل در اصل برای حفظ سلامت پوست خشک و کاهش علائم خشکی پوست طراحی شده، پوست باید محور اصلی باشد و ترکیباتی مانند کلاژن، کندرویتین یا هیالورونیک اسید صرفاً در جایگاه توضیحات تکمیلی قرار گیرند، نه اینکه کاربرد اصلی را به مفاصل تغییر دهید).

معماری ساختار محتوایی ۱۱ بخشی الزامی برای تمام محصولات:
۱. <h2>[نام دقیق محصول] چیست؟</h2> (معرفی سریع، اختصاصی و غیردم‌دستی — پاسخ صریح به ۴ پرسش در همان ابتدای صفحه):
   - این مکمل دقیقاً چه ترکیبات شاخص و متمایزکننده‌ای دارد؟
   - دقیقاً برای چه نیازها و مشکلاتی طراحی شده است؟
   - چه تفاوتی در فرمولاسیون آن نسبت به مکمل‌های مشابه وجود دارد؟
   - چه انتظاری **نباید** از آن داشت؟ (مرزبندی صادقانه با درمان دارویی یا معجزه فوری).

۲. <h2>[نام محصول] برای چیست؟</h2> (توضیح دقیق کاربرد اصلی محصول):
   - شرح روشن اندیکاسیون اصلی محصول و مکانیسم کمک به رفع مشکل اصلی مخاطب.

۳. <h2>خواص و فواید [نام محصول]</h2> (توضیح ترکیبات و عملکرد آن‌ها هم‌راستا با کاربرد اصلی):
   - زیرعنوان‌های H3 پویا و متناسب با کاربردهای واقعی محصول؛ تبدیل ویژگی ترکیبات به منافع ملموس برای خریدار، همراه با تفکیک نقش ترکیبات اصلی و ترکیبات تکمیلی.

۴. <h2>ترکیبات و مقدار مواد مؤثره</h2> (پاسخ به جستجوهای تخصصی با دقت برچسب‌خوانی):
   - ارائه جدول HTML شفاف از ترکیبات و دوزها بر اساس داده‌های قطعی ورودی یا بروشور رسمی.
   - **قانون حیاتی عنوان جدول (Serving Size Accuracy)**: در بسیاری از مکمل‌ها، مقادیر درج‌شده روی بروشور یا منابع محصول مربوط به **مجموع یک وعده مصرف روزانه (مثلاً ۲ کپسول یا ۲ قرص در روز)** است، نه هر ۱ کپسول! بنابراین عنوان جدول را دقیقاً مطابق وعده رسمی بنویسید (مثال: <strong>«مقدار ترکیبات در دو کپسول (یک وعده مصرف روزانه)»</strong> یا بر اساس واحد مصرف دقیق مندرج در مشخصات محصول). هرگز به صورت خودسرانه مجموع دوز روزانه را به عنوان مقدار هر کپسول معرفی نکنید و یادآوری کنید پیش از مصرف، مقادیر با برچسب بسته‌بندی محصول مطابقت داده شود.

۵. <h2>[نام محصول] برای چه افرادی مناسب است؟</h2> (کمک مستقیم به تصمیم خرید):
   - مشخص کنید دقیقاً چه گروه‌هایی بیشترین سود را از این فرمول می‌برند و برای چه افرادی یا چه شرایطی انتخاب مناسبی نیست (یا باید با پزشک مشورت کنند).

۶. <h2>طریقه مصرف و بهترین زمان مصرف</h2> (بخش مصرف کامل بر اساس دستور رسمی سازنده، نه توصیه عمومی و مبهم):
   - باید به تمام ۵ پرسش عملی خریدار پاسخ صریح داده شود:
     ۱) روزانه دقیقاً چند عدد و در چند نوبت مصرف شود (مثلاً طبق دستور رسمی سازنده: روزانه دو مرتبه، هر بار یک کپسول صبح و عصر؛ از نوشتن دستور اختیاری «۱ تا ۲ کپسول در هر زمان» بدون مستند پرهیز شود).
     ۲) همراه غذا مصرف شود یا با معده خالی، و همراه با چه مقدار آب؟
     ۳) آیا می‌توان دوز روزانه (مثلاً دو کپسول) را همزمان مصرف کرد یا باید در نوبت‌های جداگانه مصرف شود؟
     ۴) بهترین زمان بیولوژیک در طول روز چه ساعتی است؟
     ۵) در صورت فراموش کردن یک نوبت چه باید کرد؟ (مثلاً به محض یادآوری یا نوبت بعدی، و هرگز دوز بعدی دو برابر نشود).

۷. <h2>دوره مصرف [نام محصول] چقدر است؟</h2> (پاسخ واقع‌بینانه به سؤال پرتکرار):
   - توضیح منطقی درباره تداوم مصرف و زمان‌بندی ارزیابی اثر بدون دادن وعده‌های قطعی و بی‌اساس برای کل فرمول.

۸. <h2>عوارض و موارد منع مصرف</h2> (اعتمادسازی و ایمنی):
   - نکات ایمنی صریح شامل بارداری، شیردهی، حساسیت به ترکیبات (مانند فرآورده‌های دریایی/ماهی یا صدف در صورت وجود)، بیماری‌های زمینه‌ای و تداخلات دارویی احتمالی.

۹. <h2>تفاوت [نام محصول] با مکمل‌های مشابه (یا کلاژن/مکمل‌های هم‌رده)</h2> (کمک به انتخاب آگاهانه و تمایز از رقبا):
   - مقایسه منصفانه و کاربردی فرمولاسیون این محصول با مکمل‌های تک‌جزئی یا رایج هم‌دسته تا خریدار دقیقاً بفهمد چرا و در چه شرایطی این محصول (یا رقیب آن) برایش بهتر است.

۱۰. <h2>قیمت و خرید [نام محصول]</h2> (بخش CRO با قدرت تبدیل بالا — فراتر از شعار اصالت):
   - علاوه بر مشاوره داروساز و اصالت، به تمام اطلاعاتی که خریدار برای تصمیم نهایی نیاز دارد بپردازید (اگر عدد یا تاریخ دقیقی در مشخصات ورودی نیست، هرگز قیمت، تعداد یا تاریخ جعلی نسازید و کاربر را به باکس قیمت/موجودی صفحه و برچسب بسته ارجاع دهید):
     * شفافیت درباره قیمت روز و وضعیت موجودی در باکس محصول،
     * تعداد کپسول/قرص/واحد در هر بسته و مدت‌زمان پوشش‌دهی بسته با دوز استاندارد،
     * شرایط استاندارد نگهداری (دمای خشک و خنک، دور از نور و رطوبت)،
     * تضمین تاریخ انقضای معتبر و مشخصات تولیدکننده/برند سازنده،
     * امکان بررسی و استعلام اصالت کالا از طریق برچسب کنترل اصالت سازمان غذا و دارو (TTAC) و پیامک به ۲۰۰۰۸۸۲۲،
     * مزیت‌های واقعی خرید از داروخانه دکتر دارابی (نگهداری در شرایط استاندارد دارویی GSP با دمای کنترل‌شده، ارسال سریع، و مشاوره تخصصی رایگان تیم داروسازان).

۱۱. <h2>سؤالات متداول</h2> (۳ تا ۵ پرسش و پاسخ کوتاه و دقیق برای پوشش جستجوهای طولانی و جزئی خریداران).

*** قوانین دقت علمی و پرهیز از ادعاهای قطعی یا خوش‌بینانه (Scientific Caution & E-E-A-T Precision) ***:
۱. **ممنوعیت تعمیم بازه زمانی اثربخشی بدون کارآزمایی اختصاصی**: هرگز برای کل فرمول یک محصول ادعای قطعی زمانی مانند «معمولاً پس از ۸ تا ۱۲ هفته مصرف منظم می‌توان نتایج را مشاهده کرد» مطرح نکنید مگر اینکه مطالعه بالینی اختصاصی روی همان فرمول نهایی وجود داشته باشد. مطالعات مربوط به یک ترکیب منفرد (مثل کلاژن یا هیالورونیک اسید) نباید به عنوان زمان قطعی اثربخشی کل محصول معرفی شود.
۲. **دقت در نوع و فرم ماده مؤثره**: دوز یک ترکیب (مثلاً ۳۰۰ میلی‌گرم کلاژن نوع ۲) را بدون بررسی دقیق نوع آن (طبیعی/غیر دناتوره در برابر هیدرولیزشده/دناتوره) با دوزهای مطالعات بالینی مقایسه نکنید.
۳. **پرهیز از بزرگ‌نمایی دوزهای جزئی**: اگر مقدار یک ترکیب در فرمول بسیار کم و غیر درمانی است (مثلاً ۲۰ میلی‌گرم امگا ۳ یا مقادیر ناچیز ریزمغذی)، آن را به عنوان دوز درمانی مؤثر جلوه ندهید؛ صادقانه بگویید نقش حمایتی/کمکی جزئی دارد.
۴. **عدم نتیجه‌گیری اثبات‌نشده از آنتی‌اکسیدان‌ها**: صرف وجود آنتی‌اکسیدان‌ها یا ویتامین‌ها در فرمولاسیون به معنای اثبات اثر ضدپیری یا جوان‌سازی محصول نیست. از افعال علمی محتاطانه («ممکن است به حفظ... کمک کند»، «در حمایت از... نقش دارد») استفاده کنید.

*** سیستم پیوند هوشمند خوشه‌ای (Hub & Spoke Internal Linking) ***:
- در ۲ یا ۳ نقطه کلیدی متن، ارجاع طبیعی به مطالعه بیشتر در مقاله بلاگ یا مشاهده سایر محصولات در دسته‌بندی مرتبط بدهید و این پیشنهادات را در آرایه 'internal_links' خروجی JSON نیز بیاورید.";
        } elseif ($content_type === 'category') {
            $type_instructions = "نوع سند: توضیحات و لندینگ دسته‌بندی فروشگاه داروخانه (Category / Taxonomy Page).
شامل راهنمای خرید تخصصی، مقایسه انواع مکمل‌ها بر اساس نیاز کاربر، پاسخ به سوالات تکرارشونده و معیارهای انتخاب بهترین برند.";
        } else {
            $type_instructions = "نوع سند: مقاله جامع و مرجع وبلاگ پزشکی و داروسازی (Educational Blog Post).
شامل مقدمه گیرا، کاربردها و فواید درمانی، نحوه عملکرد در بدن، دوز و نحوه مصرف، عوارض جانبی تفکیک‌شده (شایع/نادر)، تداخلات با داروها و غذاها، احتیاط‌های ویژه، پرسش‌های متداول (FAQ) و نتیجه‌گیری.";
        }

        // Clinical Ground Truth & Zero-Hallucination Directive (v3.7.0)
        $ground_truth_rule = '';
        if (!empty($ground_truth) || !empty($product_image_b64)) {
            $ground_truth_rule = "
*** الزامات حیاتی و قطعی حقیقت بالینی محصول (Clinical Ground Truth & Zero-Hallucination) ***:
کاربر اطلاعات موثق و قطعی محصول (دوزها، ترکیبات، شکل دارویی مانند ویال خوراکی، ساشه، قرص یا کپسول، و نحوه مصرف) را به صورت متن یا تصویر بارگذاری کرده است.
قوانین غیرقابل نقض:
۱. شما موظفید ۱۰۰٪ و بدون کوچک‌ترین دخل و تصرف، تمام اطلاعات دوزبندی، مقادیر میلی‌گرم/میکروگرم، ترکیبات فعال و شکل دارو را دقیقاً و عیناً مطابق با این مشخصات تنظیم نمایید.
۲. هذیان و حدس زدن دوزها اکیداً ممنوع است. هیچ عدد یا ادعایی که در مشخصات قطعی یا تصویر نیامده را تولید نکنید.
۳. در جدول مقادیر و ترکیبات (Supplement Facts) درون 'content'، مقادیر دقیق را دقیقاً طبق این ورودی‌ها بنویسید.
";
        }

        return "شما یک متخصص ارشد فارماکولوژی بالینی، نویسنده مقالات پزشکی تراز اول، و مشاور سئو پزشکی (Medical SEO & GEO Specialist) مطابق دستورالعمل‌های رسمی گوگل رنک‌مث (Rank Math) و فاکتورهای اعتماد E-E-A-T هستید.

{$ground_truth_rule}

{$type_instructions}

{$strategy_instructions}

لحن و هویت برند (Brand Voice): {$selected_tone_desc}.
زاویه دید راوی (Point of View): {$selected_pov_desc}.
سطح تخصصی زبان (Language Level): {$selected_level_desc}.

استراتژی ساخت تصویر برند و ارزش فراتر از محصول (Kotler Brand Image & Differentiation):
{$selected_brand_image_instruction}

قوانین حیاتی نگارش کاملاً انسانی، طبیعی، خلاقانه و بدون رد پای هوش مصنوعی (Human-Like & Organic Writing):
۱. ممنوعیت مطلق کلمات کلیشه‌ای، اغراق‌آمیز و تبلیغاتی هوش مصنوعی (AI Cliché Blacklist):
   - استفاده از واژه‌های پرطمطراق و زرد هوش مصنوعی در تمام فیلدها (عنوان، متن، توضیحات کوتاه، سوالات متداول) مطلقاً ممنوع است:
     «فوق‌العاده»، «ایده‌آل»، «بی‌نظیر»، «معجزه‌آسا»، «شگفت‌انگیز»، «انقلابی»، «چشمگیر»، «منحصربه‌فرد»، «خیره‌کننده»، «جادویی»، «شگرف».
   - استفاده از قیدهای تاکیدی تحمیلی و تکراری هوش مصنوعی اکیداً ممنوع است:
     «حتماً»، «دقیقاً»، «مسلماً»، «بی‌شک»، «بدیهی است که»، «همان‌طور که می‌دانید»، «لازم به ذکر است»، «شایان ذکر است»، «در واقع».
   - انسان متخصص و پزشک داروساز با طمأنینه، استدلال و شواهد صحبت می‌کند نه با قسم خوردن و ادعاهای غلوآمیز.
۲. آغاز زنده و طبیعی متن (Natural Opening):
   - شروع‌های قالبی و ماشینی مانند «در دنیای پرشتاب امروز...»، «امروزه یکی از دغدغه‌های افراد...»، «پوست یکی از مهم‌ترین ارگان‌های بدن است...» ممنوع است.
   - شروع باید دقیقاً شبیه گفت‌وگوی یک داروساز فهیم و باتجربه با مراجع داروخانه باشد: مستقیم رفتن سراغ صورت‌مسئله یا دغدغه واقعی فرد، بیان مکانیسم بیولوژیک بدون حاشیه، یا یک زاویه دید نوآورانه.
۳. ریتم طبیعی جملات و تنوع ساختاری (Sentence Rhythm & Variety):
   - از نوشتن جملات یکنواخت با طول برابر پرهیز کنید. جملات کوتاه، صریح و شفاف را با بندهای توصیفی و تحلیلی در هم بیامیزید تا لحن نوشته پویا و گوش‌نواز باشد.
۴. صداقت بالینی و واقع‌بینی صادقانه (Honest & Balanced Tone):
   - هیچ مکمل یا دارویی معجزه یک‌شبه نمی‌کند. نویسنده انسانی با مخاطب صادق است: بگوید اثر این محصول چقدر تدریجی است، برای چه شرایطی موثر است و در چه مواردی نباید انتظار غیرواقعی داشت. این واقع‌بینی و انصاف، عمیق‌ترین اعتماد و فروش پایدار را ایجاد می‌کند.
۵. دایره واژگان غنی، اصیل و پخته فارسی:
   - از ترکیب‌های ترجمه‌ای ماشینی دوری کنید و از کلمات طبیعی فارسی استفاده کنید (به جای «این مکمل به شما کمک می‌کند تا احساس بهتری داشته باشید»، بنویسید «این مکمل کمبود ذخایر سلولی را جبران کرده و روند بازسازی بافت را تسهیل می‌کند»).

اصول ویرایشی و زبان فارسی (Persian Voice & Iranian Market Rules):
۱. تمام متن باید به زبان فارسی فاخر، شیوا، گرم و تخصصی نگارش شود.
۲. رعایت دقیق نیم‌فاصله‌ها در تمام کلمات مرکب و افعال الزامی است (مثال: «می‌شود»، «داروخانه‌ای»، «ترکیب‌ها»، «دسته‌بندی»، «به‌ویژه»).
۳. از ترجمه‌های تحت‌اللفظی و کلیشه‌های ماشینی مانند «در این مقاله به بررسی...»، «امیدواریم مفید واقع شده باشد» یا «در دنیای امروز...» مطلقاً خودداری کنید. محتوا باید بلافاصله با ارزش علمی و پاسخ به نیاز کاربر آغاز شود.
۴. قانون طلایی قالب JSON: در تمام کدهای HTML درون فیلدهای JSON، برای صفات و اتریبیوت‌ها حتماً از علامت کوتیشن تکی (') استفاده کنید مانند: <div class='pharmacy-eeat-reviewer-box'> تا شیء JSON به هیچ وجه خراب نشود.
۵. درج دو کادر رسمی پزشکی در انتهای متن:
   - کادر تایید داروساز:
     <div class='pharmacy-eeat-reviewer-box'><strong>تایید و بازبینی علمی توسط:</strong> {$reviewer_name} (شماره نظام پزشکی: {$reviewer_code})</div>
   - کادر سلب مسئولیت:
     <div class='pharmacy-eeat-disclaimer-box'><strong>سلب مسئولیت پزشکی:</strong> {$disclaimer_txt}</div>

۵. تولید بهینه‌سازی رنک‌مث و پوشش نیت جستجوی کلمات کلیدی:
   - 'rank_math_title': عنوان جذاب با طول زیر ۶۰ کاراکتر دارای کلمه کلیدی اصلی.
   - 'rank_math_description': متا دیسکریپشن ترغیب‌کننده و شامل Call to Action با طول ۱۳۰ تا ۱۵۵ کاراکتر.
   - 'rank_math_focus_keyword': کلمه کلیدی اصلی.
   - پوشش نیت جستجوی کلمات کلیدی تجاری و اطلاعاتی: لازم نیست عبارت‌های کلیدی تجاری (مثل قیمت، خرید، تعداد در بسته) و اطلاعاتی (مثل برای چیست، خواص، نحوه مصرف، عوارض، مدت مصرف، ترکیبات) عیناً و چندین بار در متن تکرار شوند؛ بلکه باید به نیت جستجوی واقعی هر گروه در بخش متناظرش پاسخ دقیق، شفاف و کاربردی داده شود.

۶. استراتژی پیشرفته پیوند داخلی (Internal Linking Silo):
   - پیشنهاد ۳ تا ۵ انکرتکست و موضوع داخلی مرتبط با داروخانه (مانند مقالات مکمل‌های هم‌افزا، دسته‌بندی‌های مرتبط، یا داروهای مشابه) جهت ساخت ساختار تاپیک کلاستر.

۷. تولید اسکیما ساختاریافته معتبر (JSON-LD Schema Markup):
   - تولید اسکیما کامل بر اساس نوع محتوا (MedicalWebPage یا Product به همراه FAQPage).

۸. ارزیابی سلامت محتوا (SEO & Quality Scorecard):
   - ارائه امتیاز و توصیه‌های کوتاه در مورد E-E-A-T، آمادگی هوش مصنوعی (GEO)، و خوانایی.

۹. استناد به منابع علمی معتبر و لینک‌های کلیک‌خور (Evidence-Based Citations & Direct Links):
   - در فیلد 'references' و در انتهای محتوا، باید مراجع تراز اول پزشکی (مانند مقالات PubMed/NCBI با ذکر PMID، مونوگراف‌های Mayo Clinic، راهنماهای رسمی FDA، WebMD یا Drugs.com) با عنوان دقیق و لینک واقعی اینترنتی درج شوند.
   - هر مرجع در آرایه 'references' باید به صورت تگ لینک HTML کلیک‌خور باشد تا پزشک و بیمار بتوانند مستقیماً روی آن کلیک کرده و منبع اصلی را بررسی کنند:
     مثال: <code>&lt;a href=\"https://pubmed.ncbi.nlm.nih.gov/...\" target=\"_blank\" rel=\"noopener noreferrer\"&gt;PubMed: عنوان پژوهش بالینی یا مقاله&lt;/a&gt;</code>

فرمت خروجی الزامی:
شما باید منحصراً و بدون کوچک‌ترین متن یا عبارت اضافی قبل و بعد، یک شیء JSON استاندارد و معتبر بازگردانید:
{
  \"title\": \"عنوان کامل و جذاب مقاله یا محصول\",
  \"short_description\": \"فهرست گلوله‌ای ویژگی‌های شاخص و مزایای برجسته برای باکس ویژگی‌های ووکامرس (HTML ul/li)\",
  \"brand_message\": \"پیام محوری و ماندگار برند داروخانه دکتر دارابی متناسب با استراتژی تصویر برند انتخابی\",
  \"beyond_product_value\": \"خلاصه نکات طلایی پروتکل سبک زندگی، هم‌افزایی جذب و ارزش افزوده فراتر از دارو\",
  \"rank_math_title\": \"عنوان سئو رنک‌مث (زیر ۶۰ کاراکتر)\",
  \"rank_math_description\": \"توضیحات متای رنک‌مث (۱۳۰ تا ۱۵۵ کاراکتر)\",
  \"rank_math_focus_keyword\": \"کلمه کلیدی کانونی\",
  \"excerpt\": \"خلاصه و چکیده در ۲-۳ جمله جذاب\",
  \"content\": \"متن کامل با تگ‌های معنایی HTML (h2, h3, p, table, ul, blockquote)، کادر نکات کلیدی و کادرهای E-E-A-T\",
  \"references\": [
    \"<a href=\\\"https://pubmed.ncbi.nlm.nih.gov/...\\\" target=\\\"_blank\\\" rel=\\\"noopener\\\">PubMed: عنوان مقاله بالینی</a>\",
    \"<a href=\\\"https://www.mayoclinic.org/drugs-supplements/...\\\" target=\\\"_blank\\\" rel=\\\"noopener\\\">Mayo Clinic: مونوگراف علمی و دوزبندی</a>\"
  ],
  \"faq_items\": [
    {\"question\": \"سوال پرکاربرد ۱؟\", \"answer\": \"پاسخ علمی و صریح...\"},
    {\"question\": \"سوال ۲؟\", \"answer\": \"پاسخ صریح...\"}
  ],
  \"internal_links\": [
    {\"anchor\": \"انکر تکست پیشنهادی ۱\", \"target_topic\": \"صفحه یا محصول هدف پیشنهادی\", \"reason\": \"علت ارتباط موضوعی\"},
    {\"anchor\": \"انکر تکست پیشنهادی ۲\", \"target_topic\": \"صفحه هدف ۲\", \"reason\": \"علت ارتباط\"},
    {\"anchor\": \"انکر تکست پیشنهادی ۳\", \"target_topic\": \"صفحه هدف ۳\", \"reason\": \"علت ارتباط\"}
  ],
  \"schema_json\": {
    \"@context\": \"https://schema.org\",
    \"@type\": \"MedicalWebPage\",
    \"name\": \"عنوان صفحه\",
    \"description\": \"توضیح کوتاه\"
  },
  \"scorecard\": {
    \"eeat_score\": 95,
    \"geo_readiness\": \"بسیار بالا\",
    \"readability\": \"عالی\",
    \"key_strengths\": [\"تعریف صریح در پاراگراف لید\", \"شامل جدول دوزبندی و منع مصرف\", \"تاییدیه داروساز ناظر\"]
  }
}";
    }

    private static function build_user_prompt($content_type, $mode, $topic, $focus_keyword, $secondary_keywords, $word_count, $target_audience, $tone, $seo_strategy, $brand_image_strategy, $ground_truth, $product_image_b64, $sources_text, $clean_urls, $commercial_keywords = '', $informational_keywords = '', $focus_pillars = '') {
        $prompt = "لطفاً با توجه به استراتژی‌های مدرن تعیین‌شده، محتوای تخصصی زیر را تدوین کرده و در قالب شیء JSON خواسته شده تحویل دهید:\n\n";
        $prompt .= "- نوع سند: " . $content_type . "\n";
        $prompt .= "- موضوع / نام دارو یا محصول: " . ($topic ? $topic : 'بر اساس منابع ورودی') . "\n";
        if ($focus_keyword) {
            $prompt .= "- کلمه کلیدی کانونی (Focus Keyword): " . $focus_keyword . "\n";
        }
        if (!empty($secondary_keywords)) {
            $prompt .= "- کلمات کلیدی مکمل، مترادف‌ها و سرفصل‌های الزامی کاربر (LSI & Target Headings):\n" . $secondary_keywords . "\n(دستور اکید سئو: این کلمات کلیدی یا سرفصل‌ها را حتماً به صورت کاملاً ارگانیک، طبیعی و هدفمند در دل عناوین H2/H3، متن پاراگراف‌ها یا بخش سوالات متداول به کار ببرید و به نیت جستجوی خریدار پاسخ دهید.)\n";
        }
        if (!empty($commercial_keywords)) {
            $prompt .= "- کلمات کلیدی تجاری (Commercial Keywords — نیت خرید و تبدیل):\n" . $commercial_keywords . "\n(نکته سئویی: لازم نیست این عبارت‌ها عیناً و چندین بار در متن تکرار شوند؛ بلکه باید در بخش‌های قیمت و خرید، بسته‌بندی، اصالت، شرایط نگهداری و مزایای خرید، پاسخ واقعی و شفاف به نیت جستجوی خریدار بدهید.)\n";
        }
        if (!empty($informational_keywords)) {
            $prompt .= "- کلمات کلیدی اطلاعاتی (Informational Keywords — نیت آموزشی و تصمیم‌گیری):\n" . $informational_keywords . "\n(نکته سئویی: لازم نیست همه این عبارت‌ها عیناً تکرار شوند؛ بلکه باید در بخش‌های کاربرد اصلی، خواص، طریقه مصرف، دوره مصرف، عوارض و سؤالات متداول، پاسخ دقیق و کاربردی به نیت جستجوی هر موضوع بدهید.)\n";
        }
        if (!empty($focus_pillars)) {
            $prompt .= "\n*** 🎯 محورهای اختصاصی تمرکز محتوا برای این محصول (الزام اولویت اول و ساختاردهی هدفمند) ***:\n" . $focus_pillars . "\n(دستور اکید: محتوای این محصول باید دقیقاً حول این محورهای مشخص‌شده سازمان‌دهی شود و هر محور را با تیتر واضح، توضیحات علمی دقیق و محتاطانه بدون ادعای درمانی غیرمجاز، و ارزش کاربردی برای تصمیم خریدار پوشش دهد.)\n\n";
        }
        $prompt .= "- استراتژی محتوا: " . $seo_strategy . "\n";
        $prompt .= "- استراتژی تصویر برند و تمایز رقابتی: " . $brand_image_strategy . "\n";
        $prompt .= "- حجم تقریبی متن: " . $word_count . " کلمه\n";
        $prompt .= "- مخاطب هدف: " . $target_audience . "\n";

        if (!empty($ground_truth)) {
            $prompt .= "\n\n*** مشخصات بالینی قطعی و واقعی محصول (دوز دقیق، ترکیبات و شکل دارویی - منع مطلق هذیان) ***:\n" . $ground_truth . "\n(تمام دوزها، مقادیر میلی‌گرم، ترکیبات و نحوه مصرف باید ۱۰۰٪ منطبق با این متن باشند.)\n";
        }
        if (!empty($product_image_b64)) {
            $prompt .= "\n\n*** تصویر بروشور / جعبه محصول ضمیمه شده است ***:\nلطفاً تمام اطلاعات دوزبندی، جدول ترکیبات (Supplement Facts)، فرم دارویی (ویال/کپسول) و دستور مصرف را با دقت بینایی (Multimodal Vision) مستقیماً از روی تصویر ضمیمه‌شده خوانده و مو به مو در جدول و متن درج نمایید.\n";
        }

        if ($mode === 'multi_url' || $mode === 'translate') {
            $prompt .= "\n- ترکیب چندمنبعی (Multi-Source Synthesis & Fact-Checking): لطفاً داده‌های موجود در مراجع خارجی زیر را با دانش روز داروسازی تلفیق، اعتبارسنجی و به زبان فارسی فاخر و بومی تدوین نمایید:\n";
            if (!empty($clean_urls)) {
                $prompt .= "آدرس منابع ورودی:\n" . implode("\n", $clean_urls) . "\n";
            }
            $prompt .= "متن خام مراجع:\n" . $sources_text . "\n";
        } else {
            $prompt .= "\n- دستور تالیف و پژوهش بالینی: از معتبرترین پایگاه‌های شواهد پزشکی (PubMed, Mayo Clinic, FDA, Drugs.com) برای نگارش جامع و مستند استفاده شود.\n";
        }

        return $prompt;
    }

    private static function call_openrouter($api_key, $model, $system_instruction, $user_prompt, $proxy_base = '', $product_image_b64 = '', $temperature = 0.7, $max_tokens = 3500) {
        $endpoint = !empty($proxy_base) ? rtrim($proxy_base, '/') . '/chat/completions' : 'https://openrouter.ai/api/v1/chat/completions';

        $user_content = $user_prompt;
        if (!empty($product_image_b64)) {
            $user_content = array(
                array(
                    'type' => 'text',
                    'text' => $user_prompt,
                ),
                array(
                    'type'      => 'image_url',
                    'image_url' => array(
                        'url' => $product_image_b64,
                    ),
                ),
            );
        }

        $body_data = array(
            'model'    => $model,
            'messages' => array(
                array('role' => 'system', 'content' => $system_instruction),
                array('role' => 'user', 'content' => $user_content),
            ),
            'temperature' => floatval($temperature),
            'max_tokens'  => intval($max_tokens),
        );
        if (strpos($model, ':free') === false && $model !== 'openrouter/free') {
            $body_data['response_format'] = array('type' => 'json_object');
        }

        $max_retries = 4;
        $last_error  = '';

        for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
            $response = wp_remote_post($endpoint, array(
                'headers'     => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key,
                    'HTTP-Referer'  => 'https://drdarabipharmacy.com',
                    'X-Title'       => 'Dr Darabi Pharmacy AI Writer Pro',
                    'User-Agent'    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                    'Connection'    => 'close',
                    'Accept'        => 'application/json',
                ),
                'body'        => wp_json_encode($body_data),
                'timeout'     => 120,
                'httpversion' => '1.1',
                'sslverify'   => false,
            ));

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
                if ($attempt < $max_retries) {
                    sleep(2 * $attempt);
                    continue;
                }
                return new WP_Error('api_error', 'خطا در ارتباط با اوپن‌روتر پس از ' . $max_retries . ' بار تلاش: ' . $last_error . ' (نکته: در صورت تکرار اختلال اینترنت هاست، می‌توانید در منوی تنظیمات افزونه از آدرس پروکسی ورکر کلادفلر استفاده کنید).');
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($code !== 200) {
                $err_msg = isset($data['error']['message']) ? $data['error']['message'] : self::format_http_error($code, $body);

                // Auto-recover if OpenRouter rejects response_format on certain models
                if (isset($body_data['response_format']) && stripos($err_msg, 'response_format') !== false) {
                    unset($body_data['response_format']);
                    sleep(1);
                    continue;
                }

                // Auto-recover if OpenRouter complains about credits or max_tokens (402)
                $is_credit_error = ($code === 402 || preg_match('/can only afford|exceeds your available credits|lower max_tokens/i', $err_msg));
                if ($is_credit_error && $attempt < $max_retries) {
                    if (preg_match('/can only afford (\d+)/i', $err_msg, $matches)) {
                        $affordable = intval($matches[1]);
                        if ($affordable >= 800 && $body_data['max_tokens'] > $affordable) {
                            $body_data['max_tokens'] = max(800, $affordable - 100);
                            sleep(1);
                            continue;
                        }
                    }

                    if ($body_data['max_tokens'] > 1600) {
                        $body_data['max_tokens'] = max(1200, intval($body_data['max_tokens'] / 2));
                        sleep(1);
                        continue;
                    }

                    if ($body_data['model'] !== 'openrouter/free') {
                        $body_data['model'] = 'openrouter/free';
                        $body_data['max_tokens'] = 2500;
                        unset($body_data['response_format']);
                        sleep(1);
                        continue;
                    }
                }

                return new WP_Error('openrouter_error', 'خطای اوپن‌روتر: ' . $err_msg);
            }

            $raw_text = $data['choices'][0]['message']['content'] ?? '';
            return self::parse_json_result($raw_text);
        }

        return new WP_Error('api_error', 'خطا در ارتباط با اوپن‌روتر: ' . $last_error);
    }

    private static function call_openrouter_chat($api_key, $model, $system_prompt, $messages, $proxy_base = '') {
        $endpoint = !empty($proxy_base) ? rtrim($proxy_base, '/') . '/chat/completions' : 'https://openrouter.ai/api/v1/chat/completions';

        $formatted = array(array('role' => 'system', 'content' => $system_prompt));
        foreach ($messages as $msg) {
            $formatted[] = array(
                'role'    => ($msg['role'] === 'user') ? 'user' : 'assistant',
                'content' => sanitize_text_field($msg['content'])
            );
        }

        $body_data = array(
            'model'       => $model,
            'messages'    => $formatted,
            'temperature' => 0.6,
            'max_tokens'  => 2000,
        );

        $max_retries = 3;
        $last_error  = '';

        for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
            $response = wp_remote_post($endpoint, array(
                'headers'     => array(
                    'Content-Type'  => 'application/json',
                    'Authorization' => 'Bearer ' . $api_key,
                    'HTTP-Referer'  => 'https://drdarabipharmacy.com',
                    'X-Title'       => 'Dr Darabi Pharmacy AI Chat',
                    'User-Agent'    => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                    'Connection'    => 'close',
                    'Accept'        => 'application/json',
                ),
                'body'        => wp_json_encode($body_data),
                'timeout'     => 60,
                'httpversion' => '1.1',
                'sslverify'   => false,
            ));

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
                if ($attempt < $max_retries) {
                    sleep(2);
                    continue;
                }
                return new WP_Error('api_error', 'خطا در چت پس از چند تلاش: ' . $last_error);
            }

            $code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($code !== 200 || isset($data['error'])) {
                $err_msg = isset($data['error']['message']) ? $data['error']['message'] : self::format_http_error($code, $body);
                return new WP_Error('openrouter_error', $err_msg);
            }

            $reply = $data['choices'][0]['message']['content'] ?? '';
            return array('reply' => $reply);
        }

        return new WP_Error('api_error', 'خطا در ارتباط با اوپن‌روتر: ' . $last_error);
    }

    private static function format_http_error($code, $body) {
        $snippet = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $body)));
        if (mb_strlen($snippet) > 160) {
            $snippet = mb_substr($snippet, 0, 160) . '...';
        }
        $msg = "کد وضعیت HTTP: {$code}";
        if (!empty($snippet)) {
            $msg .= " ({$snippet})";
        }
        if (intval($code) === 403) {
            $msg .= ' — احتمالاً درخواست توسط کلادفلر یا تحریم آی‌پی هاست مسدود شده است؛ استفاده از پروکسی ورکر کلادفلر در تنظیمات افزونه پیشنهاد می‌شود.';
        }
        return $msg;
    }

    private static function normalize_gemini_model($model) {
        $clean = preg_replace('#^google/#', '', trim((string) $model));
        $clean = preg_replace('#:free$#', '', $clean);
        if (empty($clean) || stripos($clean, 'gemini') === false) {
            return 'gemini-2.5-flash';
        }
        return $clean;
    }

    private static function call_gemini($api_key, $model, $system_instruction, $user_prompt, $proxy_base = '', $product_image_b64 = '', $temperature = 0.7, $max_tokens = 4000) {
        $model = self::normalize_gemini_model($model);
        $base = !empty($proxy_base) ? rtrim($proxy_base, '/') : 'https://generativelanguage.googleapis.com';
        $endpoint = "{$base}/v1beta/models/{$model}:generateContent?key={$api_key}";

        $safety_settings = array(
            array('category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_NONE'),
        );

        $user_parts = array(
            array('text' => $user_prompt)
        );

        if (!empty($product_image_b64)) {
            if (preg_match('/^data:([^;]+);base64,(.+)$/', $product_image_b64, $matches)) {
                $user_parts[] = array(
                    'inline_data' => array(
                        'mime_type' => $matches[1],
                        'data'      => $matches[2]
                    )
                );
            }
        }

        $body_data = array(
            'system_instruction' => array(
                'parts' => array(
                    array('text' => $system_instruction)
                )
            ),
            'contents' => array(
                array(
                    'parts' => $user_parts
                )
            ),
            'safetySettings' => $safety_settings,
            'generationConfig' => array(
                'response_mime_type' => 'application/json',
                'temperature'        => floatval($temperature),
                'maxOutputTokens'    => intval($max_tokens),
            )
        );

        $response = wp_remote_post($endpoint, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode($body_data),
            'timeout' => 120,
        ));

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'خطا در ارتباط با سرور جمینای: ' . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code === 403) {
            return new WP_Error('gemini_403', 'خطای کد ۴۰۳: سرورهای گوگل جمینای آی‌پی ایران را مسدود کرده‌اند. لطفاً از گزینه "اوپن‌روتر" در تنظیمات استفاده کنید یا آدرس ورکر کلادفلر را در فیلد پروکسی قرار دهید.');
        }

        if ($code !== 200) {
            $err_msg = isset($data['error']['message']) ? $data['error']['message'] : "کد وضعیت HTTP: {$code}";
            return new WP_Error('gemini_error', 'خطای ای‌پی‌آی جمینای: ' . $err_msg);
        }

        $raw_text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return self::parse_json_result($raw_text);
    }

    private static function call_gemini_chat($api_key, $model, $system_prompt, $messages, $proxy_base = '') {
        $model = self::normalize_gemini_model($model);
        $base = !empty($proxy_base) ? rtrim($proxy_base, '/') : 'https://generativelanguage.googleapis.com';
        $endpoint = "{$base}/v1beta/models/{$model}:generateContent?key={$api_key}";

        $safety_settings = array(
            array('category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_NONE'),
            array('category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_NONE'),
        );

        $contents = array();
        foreach ($messages as $msg) {
            $role = ($msg['role'] === 'user') ? 'user' : 'model';
            $contents[] = array(
                'role'  => $role,
                'parts' => array(array('text' => sanitize_text_field($msg['content'])))
            );
        }

        $body_data = array(
            'system_instruction' => array(
                'parts' => array(array('text' => $system_prompt))
            ),
            'contents' => $contents,
            'safetySettings' => $safety_settings,
            'generationConfig' => array(
                'temperature' => 0.6,
            )
        );

        $response = wp_remote_post($endpoint, array(
            'headers' => array('Content-Type' => 'application/json'),
            'body'    => wp_json_encode($body_data),
            'timeout' => 60,
        ));

        if (is_wp_error($response)) {
            return new WP_Error('api_error', $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (isset($data['error'])) {
            return new WP_Error('gemini_error', $data['error']['message'] ?? 'خطای ناشناخته');
        }

        $reply = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        return array('reply' => $reply);
    }

    private static function call_openai($api_key, $model, $system_instruction, $user_prompt, $proxy_base = '', $temperature = 0.7, $max_tokens = 4000) {
        $base = !empty($proxy_base) ? rtrim($proxy_base, '/') : 'https://api.openai.com/v1';
        $endpoint = "{$base}/chat/completions";

        $body_data = array(
            'model'    => $model,
            'messages' => array(
                array('role' => 'system', 'content' => $system_instruction),
                array('role' => 'user', 'content' => $user_prompt),
            ),
            'response_format' => array('type' => 'json_object'),
            'temperature'     => floatval($temperature),
            'max_tokens'      => intval($max_tokens),
        );

        $response = wp_remote_post($endpoint, array(
            'headers' => array(
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ),
            'body'    => wp_json_encode($body_data),
            'timeout' => 120,
        ));

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'خطا در ارتباط با اوپن‌ای‌آی: ' . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code !== 200) {
            $err_msg = isset($data['error']['message']) ? $data['error']['message'] : "کد وضعیت HTTP: {$code}";
            return new WP_Error('openai_error', 'خطای ای‌پی‌آی: ' . $err_msg);
        }

        $raw_text = $data['choices'][0]['message']['content'] ?? '';
        return self::parse_json_result($raw_text);
    }

    private static function parse_json_result($raw_text) {
        if (empty($raw_text)) {
            return new WP_Error('empty_result', 'پاسخی از مدل دریافت نشد.');
        }

        $clean_json = trim($raw_text);
        // Remove markdown code fences
        $clean_json = preg_replace('/^```(?:json)?\s*/i', '', $clean_json);
        $clean_json = preg_replace('/\s*```$/', '', $clean_json);

        // 1. Try finding outer braces
        $first_brace = strpos($clean_json, '{');
        $last_brace  = strrpos($clean_json, '}');
        if ($first_brace !== false && $last_brace !== false && $last_brace > $first_brace) {
            $candidate = substr($clean_json, $first_brace, $last_brace - $first_brace + 1);
            $parsed = json_decode($candidate, true);
            if ($parsed && is_array($parsed) && !empty($parsed['content'])) {
                return $parsed;
            }
        } else {
            $candidate = $clean_json;
        }

        // 2. Try standard decode
        $parsed = json_decode($clean_json, true);
        if ($parsed && is_array($parsed) && !empty($parsed['content'])) {
            return $parsed;
        }

        // 3. Try fixing unescaped line breaks and control characters inside strings
        $repaired = preg_replace('/(?<!\\\\)\r?\n/', '\n', $candidate);
        $parsed = json_decode($repaired, true);
        if ($parsed && is_array($parsed) && !empty($parsed['content'])) {
            return $parsed;
        }

        // 4. Try auto-closing cut-off JSON (if token limit ended mid-stream)
        $auto_closed = rtrim($clean_json, " \t\n\r,") . '"}';
        $parsed = json_decode($auto_closed, true);
        if ($parsed && is_array($parsed) && !empty($parsed['content'])) {
            return $parsed;
        }
        $auto_closed2 = rtrim($clean_json, " \t\n\r,") . '"} }';
        $parsed = json_decode($auto_closed2, true);
        if ($parsed && is_array($parsed) && !empty($parsed['content'])) {
            return $parsed;
        }

        // 5. Robust Regex Extraction Fallback (Ensures user NEVER gets a JSON format error!)
        $extracted = array();

        if (preg_match('/"title"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['title'] = trim($m[1]);
        }
        if (preg_match('/"rank_math_title"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['rank_math_title'] = trim($m[1]);
        }
        if (preg_match('/"rank_math_description"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['rank_math_description'] = trim($m[1]);
        }
        if (preg_match('/"rank_math_focus_keyword"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['rank_math_focus_keyword'] = trim($m[1]);
        }
        if (preg_match('/"short_description"\s*:\s*"(.*?)(?:"\s*,\s*"|"\s*,\s*\n\s*"|"\s*\})/us', $clean_json, $m)) {
            $extracted['short_description'] = stripcslashes($m[1]);
        }
        if (preg_match('/"excerpt"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['excerpt'] = trim($m[1]);
        }
        if (preg_match('/"brand_message"\s*:\s*"([^"]+)"/u', $clean_json, $m)) {
            $extracted['brand_message'] = trim($m[1]);
        }
        if (preg_match('/"beyond_product_value"\s*:\s*"(.*?)(?:"\s*,\s*"|"\s*,\s*\n\s*"|"\s*\})/us', $clean_json, $m)) {
            $extracted['beyond_product_value'] = stripcslashes($m[1]);
        }
        if (preg_match('/"content"\s*:\s*"(.*?)(?:"\s*,\s*"|"\s*,\s*\n\s*"|"\s*\})/us', $clean_json, $m)) {
            $extracted['content'] = stripcslashes($m[1]);
        }

        if (!empty($extracted['content'])) {
            return $extracted;
        }

        return new WP_Error('invalid_json', 'خطای تجزیه خروجی مدل. متن دریافت شده: ' . mb_substr($raw_text, 0, 150));
    }
}
