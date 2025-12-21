<?php

/**
 * Plugin Name: Advanced Products Sync
 * Description: إضافة ووردبريس لمزامنة المنتجات من API خارجي مع WooCommerce، تدعم المنتجات البسيطة والمتغيرة مع سمات Color وSize، الفئات الهرمية، إدارة الكاش، وإضافة الصور.
 * Version: 3.5
 * Author: Eng:Ahmed Ali
 * License: GPL2
 * Text Domain: advanced-products-sync
 */

/**
 * منع الوصول المباشر إلى ملف الإضافة.
 */
if (!defined('ABSPATH')) {
    exit;
}

// =====================================================
// 0) صفحة الإعدادات (لإدخال البيانات الحساسة)
// =====================================================
add_action('admin_menu', 'aps_add_settings_page');
function aps_add_settings_page()
{
    add_submenu_page(
        'tools.php',
        'إعدادات Advanced Products Sync',
        'Advanced Products Sync',
        'manage_options',
        'aps-settings',
        'aps_render_settings_page'
    );
}

function aps_render_settings_page()
{
    if (isset($_POST['aps_save_settings'])) {
        update_option('aps_api_username', sanitize_text_field($_POST['username']));
        update_option('aps_api_password', sanitize_text_field($_POST['password']));
        update_option('aps_encryption_key', sanitize_text_field($_POST['encryption_key']));
        update_option('aps_api_iv', sanitize_text_field($_POST['api_iv']));
        update_option('aps_main_categories_url', esc_url_raw($_POST['main_categories_url']));
        update_option('aps_default_image_url', esc_url_raw($_POST['default_image_url']));
        echo '<div class="updated"><p>تم حفظ الإعدادات بنجاح!</p></div>';
    }

    $username = get_option('aps_api_username', 'your_username_here');
    $password = get_option('aps_api_password', 'your_password_here');
    $encryption_key = get_option('aps_encryption_key', 'your_encryption_key_here');
    $api_iv = get_option('aps_api_iv', 'your_iv_here');
    $main_categories_url = get_option('aps_main_categories_url', 'https://your-api.com/api/Category/GetMainCategory');
    $default_image_url = get_option('aps_default_image_url', 'https://via.placeholder.com/800');
?>
    <div class="wrap">
        <h1>إعدادات Advanced Products Sync</h1>
        <form method="post">
            <table class="form-table">
                <tr>
                    <th>اسم المستخدم (Basic Auth)</th>
                    <td><input type="text" name="username" value="<?php echo esc_attr($username); ?>" class="regular-text" placeholder="your_username_here" /></td>
                </tr>
                <tr>
                    <th>كلمة المرور (Basic Auth)</th>
                    <td><input type="password" name="password" value="<?php echo esc_attr($password); ?>" class="regular-text" placeholder="your_password_here" /></td>
                </tr>
                <tr>
                    <th>مفتاح التشفير (32 حرف)</th>
                    <td><input type="text" name="encryption_key" value="<?php echo esc_attr($encryption_key); ?>" class="regular-text" placeholder="your_encryption_key_here" /></td>
                </tr>
                <tr>
                    <th>IV (16 حرف)</th>
                    <td><input type="text" name="api_iv" value="<?php echo esc_attr($api_iv); ?>" class="regular-text" placeholder="your_iv_here" /></td>
                </tr>
                <tr>
                    <th>رابط الفئات الرئيسية</th>
                    <td><input type="url" name="main_categories_url" value="<?php echo esc_attr($main_categories_url); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th>صورة افتراضية (إذا مفيش صورة)</th>
                    <td><input type="url" name="default_image_url" value="<?php echo esc_attr($default_image_url); ?>" class="regular-text" /></td>
                </tr>
            </table>
            <?php submit_button('حفظ الإعدادات', 'primary', 'aps_save_settings'); ?>
        </form>
        <p><strong>ملاحظة:</strong> احفظ الإعدادات قبل تشغيل المزامنة.</p>
    </div>
<?php
}

/**
 * إضافة ملفات JavaScript وCSS لواجهة الإدارة.
 */
function aps_enqueue_scripts()
{
    wp_enqueue_script('jquery');
    wp_enqueue_style('aps-css', plugin_dir_url(__FILE__) . 'aps.css', [], rand());
}
add_action('admin_enqueue_scripts', 'aps_enqueue_scripts');

/**
 * جلب البيانات من API مع الكاش.
 */
function aps_fetch_api_data($url)
{
    $cache_key = 'aps_api_response_' . md5($url);
    $cached = get_transient($cache_key);
    if ($cached && !isset($_POST['clear_cache'])) {
        error_log("ℹ️ من الكاش: $url");
        return $cached;
    }

    $username = get_option('aps_api_username');
    $password = get_option('aps_api_password');
    $key = get_option('aps_encryption_key');
    $iv = get_option('aps_api_iv');

    if (empty($username) || empty($password) || empty($key) || empty($iv)) {
        error_log("⚠️ إعدادات API ناقصة");
        return false;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode("$username:$password"),
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);

    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($code != 200 || $error) {
        error_log("⚠️ فشل API: $url | Code: $code | Error: $error");
        return false;
    }

    $decoded = base64_decode($response);
    if ($decoded === false) return false;

    $decrypted = openssl_decrypt($decoded, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($decrypted === false) return false;

    $data = json_decode($decrypted, true);
    if (!is_array($data)) return false;

    set_transient($cache_key, $data, HOUR_IN_SECONDS);
    return $data;
}

/**
 * حذف الفئات غير الموجودة في API.
 */
function aps_delete_unused_categories($category_mapping)
{
    $args = [
        'taxonomy' => 'product_cat',
        'hide_empty' => false,
        'fields' => 'ids',
    ];

    $woo_categories = get_terms($args);

    foreach ($woo_categories as $term_id) {
        $category_id = get_term_meta($term_id, '_api_category_id', true);
        if ($category_id && !array_key_exists($category_id, $category_mapping)) {
            wp_delete_term($term_id, 'product_cat');
            error_log("🗑️ تم حذف الفئة Term ID: $term_id لأنها لم تعد موجودة في API (CategoryId: $category_id)");
        }
    }
}

/**
 * جلب وإنشاء الفئات الهرمية.
 */
function aps_fetch_categories()
{
    $category_mapping = [];

    // 1. جلب الفئات الرئيسية من GetMainCategory
    $main_categories_url = get_option('aps_main_categories_url', 'https://your-api.com/api/Category/GetMainCategory');
    $main_categories = aps_fetch_api_data($main_categories_url);

    if ($main_categories === false || empty($main_categories)) {
        error_log("⚠️ فشل جلب الفئات الرئيسية أو الفئات فارغة.");
        return [];
    }

    // 2. إنشاء الفئات الرئيسية من GetMainCategory
    foreach ($main_categories as $main_category) {
        $main_category_id = intval($main_category['CategoryId'] ?? 0);
        $main_category_name = sanitize_text_field($main_category['CategoryArName'] ?? '');
        if ($main_category_id && $main_category_name) {
            $main_term_id = aps_create_category($main_category_id, $main_category_name, 0, $main_category['CategoryImage'] ?? '');
            if ($main_term_id) {
                $category_mapping[$main_category_id] = $main_term_id;
                error_log("✅ تم إنشاء الفئة الرئيسية: $main_category_name (ID: $main_category_id, Term ID: $main_term_id)");
            } else {
                error_log("⚠️ فشل إنشاء الفئة الرئيسية: $main_category_name (ID: $main_category_id)");
            }
        }
    }

    // 3. جلب جميع الفئات الفرعية باستخدام GetCategoryByParentId
    $parent_ids = array_unique(array_merge(
        array_keys($category_mapping),
        [3] // مثال ParentCategoryId إضافي
    ));

    // 4. جمع الفئات الرئيسية المفقودة من الفئات الفرعية
    $missing_parents = [];
    foreach ($parent_ids as $parent_id) {
        $sub_categories_url = "YourBaseUrlHere/api/Category/GetCategoryByParentId?Parent=$parent_id";
        $sub_categories = aps_fetch_api_data($sub_categories_url);
        if ($sub_categories && !empty($sub_categories)) {
            foreach ($sub_categories as $sub_category) {
                $sub_parent_id = intval($sub_category['ParentCategoryId'] ?? 0);
                $parent_category_name = sanitize_text_field($sub_category['ParentCategoryArName'] ?? '');
                if ($sub_parent_id && $parent_category_name && !isset($category_mapping[$sub_parent_id])) {
                    $missing_parents[$sub_parent_id] = $parent_category_name;
                }
            }
        }
    }

    // 5. إنشاء الفئات الرئيسية المفقودة
    foreach ($missing_parents as $parent_id => $parent_name) {
        $parent_term_id = aps_create_category($parent_id, $parent_name, 0, '');
        if ($parent_term_id) {
            $category_mapping[$parent_id] = $parent_term_id;
            error_log("✅ تم إنشاء الفئة الرئيسية المفقودة: $parent_name (ID: $parent_id, Term ID: $parent_term_id)");
        } else {
            error_log("⚠️ فشل إنشاء الفئة الرئيسية المفقودة: $parent_name (ID: $parent_id)");
        }
    }

    // 6. إنشاء الفئات الفرعية
    foreach ($parent_ids as $parent_id) {
        $sub_categories_url = "YourBaseUrlHere/api/Category/GetCategoryByParentId?Parent=$parent_id";
        $sub_categories = aps_fetch_api_data($sub_categories_url);
        if ($sub_categories && !empty($sub_categories)) {
            foreach ($sub_categories as $sub_category) {
                $sub_category_id = intval($sub_category['CategoryId'] ?? 0);
                $sub_category_name = sanitize_text_field($sub_category['CategoryArName'] ?? '');
                $sub_parent_id = intval($sub_category['ParentCategoryId'] ?? 0);
                if ($sub_category_id && $sub_category_name && $sub_parent_id && isset($category_mapping[$sub_parent_id])) {
                    $sub_term_id = aps_create_category($sub_category_id, $sub_category_name, $category_mapping[$sub_parent_id], $sub_category['CategoryImage'] ?? '');
                    if ($sub_term_id) {
                        $category_mapping[$sub_category_id] = $sub_term_id;
                        error_log("✅ تم إنشاء الفئة الفرعية: $sub_category_name (ID: $sub_category_id, Term ID: $sub_term_id, Parent ID: $sub_parent_id)");
                    } else {
                        error_log("⚠️ فشل إنشاء الفئة الفرعية: $sub_category_name (ID: $sub_category_id, Parent ID: $sub_parent_id)");
                    }
                }
            }
        } else {
            error_log("⚠️ لا توجد فئات فرعية للفئة الرئيسية ID: $parent_id أو فشل جلب البيانات.");
        }
    }

    aps_delete_unused_categories($category_mapping);
    return $category_mapping;
}

/**
 * دالة لإضافة صورة الفئة.
 */
function aps_set_category_thumbnail($term_id, $image_url)
{
    if (empty($image_url)) {
        error_log("⚠️ رابط صورة الفئة فارغ لـ Term ID: $term_id");
        return false;
    }

    $filename = basename($image_url);
    $image_data = wp_remote_get($image_url, ['timeout' => 30, 'sslverify' => false]);

    if (is_wp_error($image_data)) {
        error_log("⚠️ فشل جلب صورة الفئة لـ Term ID: $term_id: " . $image_data->get_error_message());
        return false;
    }

    if ($image_data['response']['code'] !== 200) {
        error_log("⚠️ كود استجابة غير صحيح لصورة الفئة: $image_url: " . $image_data['response']['code']);
        return false;
    }

    $upload = wp_upload_bits($filename, null, $image_data['body']);
    if ($upload['error']) {
        error_log("⚠️ فشل رفع صورة الفئة لـ Term ID: $term_id: " . $upload['error']);
        return false;
    }

    $attachment = [
        'post_title' => $filename,
        'post_mime_type' => $image_data['headers']['content-type'],
        'post_content' => '',
        'post_status' => 'inherit'
    ];
    $attachment_id = wp_insert_attachment($attachment, $upload['file']);
    if (is_wp_error($attachment_id)) {
        error_log("⚠️ فشل إنشاء مرفق صورة الفئة لـ Term ID: $term_id: " . $attachment_id->get_error_message());
        return false;
    }

    require_once(ABSPATH . 'wp-admin/includes/image.php');
    $attach_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
    wp_update_attachment_metadata($attachment_id, $attach_data);

    update_term_meta($term_id, 'thumbnail_id', $attachment_id);
    error_log("✅ تم إضافة صورة الفئة لـ Term ID: $term_id");
    return $attachment_id;
}

/**
 * إنشاء أو جلب تصنيف.
 */
function aps_create_category($category_id, $name, $parent_id = 0, $image_url = '')
{
    $category_slug = sanitize_title($name);
    $term = get_term_by('slug', $category_slug, 'product_cat');

    if (!$term) {
        $term_args = ['slug' => $category_slug];
        if ($parent_id) {
            $term_args['parent'] = $parent_id;
        }
        $term = wp_insert_term($name, 'product_cat', $term_args);
        if (!is_wp_error($term)) {
            $term = get_term($term['term_id'], 'product_cat');
            update_term_meta($term->term_id, '_api_category_id', $category_id);
            if (!empty($image_url)) {
                aps_set_category_thumbnail($term->term_id, $image_url);
            }
        }
    } else {
        update_term_meta($term->term_id, '_api_category_id', $category_id);
        if (!empty($image_url)) {
            aps_set_category_thumbnail($term->term_id, $image_url);
        }
    }

    return ($term && !is_wp_error($term)) ? $term->term_id : false;
}

/**
 * إعداد سمات اللون والمقاس على المنتج الأب بناءً على Product_ColorsSizes
 */
function aps_setup_color_size_attributes_on_parent($product_id, $main_product)
{
    $colors  = [];
    $sizes   = [];
    $color_slugs = [];
    $size_slugs = [];
    if (!empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes'])) {
        foreach ($main_product['Product_ColorsSizes'] as $variant) {
            $color = sanitize_text_field($variant['ColorArName'] ?? '');
            $size  = sanitize_text_field($variant['SizeName'] ?? '');

            if (!empty($color) && !in_array($color, $colors, true)) {
                $colors[] = $color;
            }
            if (!empty($size) && !in_array($size, $sizes, true)) {
                $sizes[] = $size;
            }
        }
    }

    $attributes = [];

    if (!empty($colors)) {
        $attributes['pa_color'] = [
            'name'         => 'pa_color',
            'value'        => '',
            'position'     => 0,
            'is_visible'   => 1,
            'is_variation' => 1,
            'is_taxonomy'  => 1,
            'options'      => [],
        ];

        foreach ($colors as $color) {
            $slug = sanitize_title($color);
            $term = get_term_by('slug', $slug, 'pa_color');

            if (!$term) {
                $term = wp_insert_term($color, 'pa_color', ['slug' => $slug]);
                if (!is_wp_error($term)) {
                    $term = get_term($term['term_id'], 'pa_color');
                }
            }

            if ($term && !is_wp_error($term)) {
                $attributes['pa_color']['options'][] = $term->slug;
                $color_slugs[] = $term->slug;
            }
        }
        // تعيين مصطلحات الألوان للمنتج، مع إزالة القديمة
        if (!empty($color_slugs)) {
            wp_set_object_terms($product_id, $color_slugs, 'pa_color', false);
        } else {
            // إزالة جميع مصطلحات الألوان إذا لم يعد هناك ألوان
            wp_set_object_terms($product_id, [], 'pa_color', false);
        }
    }

    if (!empty($sizes)) {
        $attributes['pa_size'] = [
            'name'         => 'pa_size',
            'value'        => '',
            'position'     => 1,
            'is_visible'   => 1,
            'is_variation' => 1,
            'is_taxonomy'  => 1,
            'options'      => [],
        ];

        foreach ($sizes as $size) {
            $slug = sanitize_title($size);
            $term = get_term_by('slug', $slug, 'pa_size');

            if (!$term) {
                $term = wp_insert_term($size, 'pa_size', ['slug' => $slug]);
                if (!is_wp_error($term)) {
                    $term = get_term($term['term_id'], 'pa_size');
                }
            }

            if ($term && !is_wp_error($term)) {
                $attributes['pa_size']['options'][] = $term->slug;
                $size_slugs[] = $term->slug;
            }
        }
        // تعيين مصطلحات المقاسات للمنتج، مع إزالة القديمة
        if (!empty($size_slugs)) {
            wp_set_object_terms($product_id, $size_slugs, 'pa_size', false);
        } else {
            // إزالة جميع مصطلحات المقاسات إذا لم يعد هناك مقاسات
            wp_set_object_terms($product_id, [], 'pa_size', false);
        }
    }

    update_post_meta($product_id, '_product_attributes', $attributes);
}

/**
 * معالجة المتغيرات للمنتجات المتغيرة مع إدارة المخزون الذكي.
 */
function aps_process_product_variations($product_id, $main_product, &$messages = [])
{
    global $wpdb;

    $parent_sku = get_post_meta($product_id, '_sku', true);

    $existing_variations = wc_get_products([
        'post_type' => 'product_variation',
        'post_parent' => $product_id,
        'posts_per_page' => -1,
        'fields' => 'ids',
    ]);

    $existing_variation_data = [];
    foreach ($existing_variations as $variation_id) {
        $var_sku = get_post_meta($variation_id, '_sku', true);
        $color = get_post_meta($variation_id, '_color_ar_name', true);
        $size = get_post_meta($variation_id, '_size_name', true);
        // نستخدم مفتاح يعتمد على اللون والمقاس لتحديد المتغيرات التي يجب الاحتفاظ بها
        $key = "{$color}_{$size}";
        if ($color && $size) {
            $existing_variation_data[$key] = [
                'id' => $variation_id,
                'sku' => $var_sku
            ];
        }
    }

    $used_variation_keys = [];
    $sku_counter = [];
    if (!empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes'])) {
        foreach ($main_product['Product_ColorsSizes'] as $index => $variant) {
            $color_ar_name = sanitize_text_field($variant['ColorArName'] ?? '');
            $size_name = sanitize_text_field($variant['SizeName'] ?? '');
            $stock_quantity = intval($variant['StockQuantity'] ?? 0);
            $barcode = sanitize_text_field($variant['Barcode'] ?? '');
            $sku = sanitize_text_field($main_product['ProductCode'] ?? '');

            if (empty($color_ar_name) || empty($size_name)) {
                $messages[] = "<div class='error'>⚠️ تخطي متغير بسبب بيانات غير صالحة: Color: $color_ar_name, Size: $size_name</div>";
                error_log("⚠️ تخطي متغير بسبب بيانات غير صالحة: Color: $color_ar_name, Size: $size_name");
                continue;
            }

            $variation_key = "{$color_ar_name}_{$size_name}";
            if (in_array($variation_key, $used_variation_keys, true)) {
                $messages[] = "<div class='notice'>ℹ️ تخطي متغير مكرر: Color: $color_ar_name, Size: $size_name</div>";
                error_log("ℹ️ تخطي متغير مكرر: Color: $color_ar_name, Size: $size_name");
                continue;
            }

            $base_sku = $barcode ?: $sku . '_' . sanitize_title($color_ar_name) . '_' . sanitize_title($size_name);
            $sku_counter[$base_sku] = isset($sku_counter[$base_sku]) ? $sku_counter[$base_sku] + 1 : 1;
            $variation_sku = $sku_counter[$base_sku] > 1 ? $base_sku . '_' . $index : $base_sku;

            if ($variation_sku === $parent_sku) {
                $variation_sku = $variation_sku . '_var_' . $index;
                $messages[] = "<div class='notice'>ℹ️ SKU المتغير متطابق مع SKU المنتج الرئيسي: $parent_sku تم تعديله إلى: $variation_sku</div>";
                error_log("ℹ️ SKU المتغير متطابق مع SKU المنتج الرئيسي: $parent_sku تم تعديله إلى: $variation_sku");
            }

            $existing_variation_id = wc_get_product_id_by_sku($variation_sku);
            if ($existing_variation_id && $existing_variation_id != $product_id) {
                $variation_sku = $variation_sku . '_' . $index;
                $messages[] = "<div class='notice'>ℹ️ SKU المتغير مكرر: $variation_sku تم تعديله إلى: $variation_sku</div>";
                error_log("ℹ️ SKU المتغير مكرر: $variation_sku تم تعديله إلى: $variation_sku");
            }

            $variation_attributes = [
                'attribute_pa_color' => sanitize_title($color_ar_name),
                'attribute_pa_size' => sanitize_title($size_name),
            ];

            $regular_price = floatval($main_product['Price'] ?? 0);
            $sale_price = floatval($main_product['SalePrice'] ?? $main_product['PriceAfterDiscount'] ?? 0);
            $final_price = $sale_price > 0 && $sale_price < $regular_price ? $sale_price : $regular_price;

            if (isset($existing_variation_data[$variation_key])) {
                $variation_id = $existing_variation_data[$variation_key]['id'];
                $variation = new WC_Product_Variation($variation_id);
                if (!$variation) {
                    $messages[] = "<div class='error'>⚠️ فشل جلب المتغير SKU: $variation_sku</div>";
                    error_log("⚠️ فشل جلب المتغير SKU: $variation_sku");
                    continue;
                }

                $current_stock = (int) $variation->get_stock_quantity();
                $last_api_stock = (int) get_post_meta($variation_id, '_last_api_stock', true);

                $messages[] = "<div class='success'>ℹ️ قبل التحديث لـ SKU: $variation_sku, _last_api_stock=$last_api_stock, current_stock=$current_stock</div>";
                error_log("ℹ️ قبل التحديث لـ SKU: $variation_sku, _last_api_stock=$last_api_stock, current_stock=$current_stock");

                $is_first_update = ($last_api_stock === 0 && $current_stock > 0);
                if ($is_first_update) {
                    $final_stock = $current_stock;
                    $messages[] = "<div class='success'>ℹ️ أول تحديث لـ SKU: $variation_sku, استخدام الكمية الحالية: $current_stock</div>";
                    error_log("ℹ️ أول تحديث لـ SKU: $variation_sku, استخدام الكمية الحالية: $current_stock");
                } else {
                    $stock_difference = $stock_quantity - $last_api_stock;
                    $final_stock = $current_stock + $stock_difference;
                    if ($final_stock < 0) {
                        $final_stock = 0;
                        $messages[] = "<div class='success'>⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$variation_sku</div>";
                        error_log("⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$variation_sku");
                    }
                }

                $current_price = (float) $variation->get_price();
                $current_attributes = $variation->get_attributes();
                $var_needs_update = (abs($current_price - $final_price) > 0.0001 || $current_stock !== $final_stock || $current_attributes != $variation_attributes);

                if ($var_needs_update) {
                    $variation->set_attributes($variation_attributes);
                    $variation->set_sku($variation_sku);
                    $variation->set_price($final_price);
                    $variation->set_regular_price($regular_price);
                    $variation->set_sale_price($sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
                    $variation->set_manage_stock(true);
                    $variation->set_stock_quantity($final_stock);
                    $variation->set_stock_status($final_stock > 0 ? 'instock' : 'outofstock');

                    try {
                        $variation->save();
                        update_post_meta($variation_id, '_api_color_id', intval($variant['ColorID'] ?? 0));
                        update_post_meta($variation_id, '_api_size_id', intval($variant['SizeID'] ?? 0));
                        update_post_meta($variation_id, '_last_api_stock', $stock_quantity);
                        update_post_meta($variation_id, '_color_ar_name', $color_ar_name);
                        update_post_meta($variation_id, '_size_name', $size_name);
                        $messages[] = "<div class='success'>✅ تم تحديث المتغير SKU: $variation_sku (Price: $final_price, Stock: $final_stock)</div>";
                        error_log("✅ تم تحديث المتغير SKU: $variation_sku للمنتج ID: $product_id (Price: $final_price, Stock: $final_stock)");
                    } catch (Exception $e) {
                        $messages[] = "<div class='error'>⚠️ فشل تحديث المتغير SKU: $variation_sku: " . esc_html($e->getMessage()) . "</div>";
                        error_log("⚠️ فشل تحديث المتغير SKU: $variation_sku للمنتج ID: $product_id: " . $e->getMessage());
                    }
                } else {
                    $messages[] = "<div class='notice'>ℹ️ المتغير SKU: $variation_sku لا يحتاج إلى تحديث</div>";
                    error_log("ℹ️ المتغير SKU: $variation_sku للمنتج ID: $product_id لا يحتاج إلى تحديث");
                }
                $used_variation_keys[] = $variation_key;
                continue;
            }



            // إنشاء متغير جديد
            $variation_post = [
                'post_title' => "متغير #$variation_sku",
                'post_status' => 'publish',
                'post_parent' => $product_id,
                'post_type' => 'product_variation'
            ];
            $variation_id = wp_insert_post($variation_post);

            if (is_wp_error($variation_id)) {
                $messages[] = "<div class='error'>⚠️ خطأ في إضافة متغير للمنتج $sku: " . esc_html($variation_id->get_error_message()) . "</div>";
                error_log("⚠️ خطأ في إضافة متغير للمنتج $sku: " . $variation_id->get_error_message());
                continue;
            }

            $variation = new WC_Product_Variation($variation_id);
            $variation->set_attributes($variation_attributes);
            $variation->set_sku($variation_sku);
            $variation->set_price($final_price);
            $variation->set_regular_price($regular_price);
            $variation->set_sale_price($sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
            $variation->set_manage_stock(true);
            $variation->set_stock_quantity($stock_quantity);
            $variation->set_stock_status($stock_quantity > 0 ? 'instock' : 'outofstock');

            try {
                $variation->save();
                update_post_meta($variation_id, '_api_color_id', intval($variant['ColorID'] ?? 0));
                update_post_meta($variation_id, '_api_size_id', intval($variant['SizeID'] ?? 0));
                update_post_meta($variation_id, '_last_api_stock', $stock_quantity);
                update_post_meta($variation_id, '_color_ar_name', $color_ar_name);
                update_post_meta($variation_id, '_size_name', $size_name);
                $messages[] = "<div class='success'>✅ تم إنشاء متغير جديد SKU: $variation_sku (Stock: $stock_quantity)</div>";
                error_log("✅ تم إنشاء متغير جديد SKU: $variation_sku للمنتج ID: $product_id (Stock: $stock_quantity)");
            } catch (Exception $e) {
                $messages[] = "<div class='error'>⚠️ فشل إضافة المتغير SKU: $variation_sku: " . esc_html($e->getMessage()) . "</div>";
                error_log("⚠️ فشل إضافة المتغير SKU: $variation_sku للمنتج ID: $product_id: " . $e->getMessage());
            }
            $used_variation_keys[] = $variation_key;
        }
    }

    // حذف المتغيرات غير المستخدمة
    foreach ($existing_variation_data as $key => $data) {
        if (!in_array($key, $used_variation_keys, true)) {
            wp_delete_post($data['id'], true);
            $messages[] = "<div class='notice'>🗑️ تم حذف المتغير القديم SKU: {$data['sku']}</div>";
            error_log("🗑️ تم حذف المتغير القديم SKU: {$data['sku']} للمنتج ID: $product_id");
        }
    }
}

/**
 * إضافة أو تحديث المنتجات في WooCommerce بناءً على بيانات API.
 */
function aps_add_products_to_woocommerce($products, $category_mapping, $delete_unused = false, $category_id = 0)
{
    global $wpdb;
    $imported_skus = [];
    $messages = [];
    $processed_skus = [];

    if (!class_exists('WooCommerce')) {
        $messages[] = '<div class="error">⚠️ WooCommerce غير مفعل.</div>';
        error_log('⚠️ WooCommerce غير مفعل.');
        return ['imported_skus' => [], 'messages' => $messages];
    }

    if (empty($products)) {
        $messages[] = '<div class="error">⚠️ لا توجد منتجات لإضافتها.</div>';
        error_log('⚠️ لا توجد منتجات لإضافتها.');
        return ['imported_skus' => [], 'messages' => $messages];
    }

    // إنشاء السمات Color و Size إن لم تكن موجودة
    $attributes_to_create = [
        'pa_color' => 'Color',
        'pa_size'  => 'Size',
    ];

    foreach ($attributes_to_create as $slug => $name) {
        if (!taxonomy_exists($slug)) {
            $attribute_id = wc_create_attribute([
                'name' => $name,
                'slug' => $slug,
                'type' => 'select',
                'order_by' => 'menu_order',
                'has_archives' => false
            ]);

            if (!is_wp_error($attribute_id)) {
                register_taxonomy($slug, ['product'], [
                    'labels' => ['name' => $name],
                    'public' => true,
                    'hierarchical' => false
                ]);
                $messages[] = "<div class='success'>✅ تم إنشاء سمة جديدة: $name</div>";
                error_log("✅ تم إنشاء سمة جديدة: $name");
            } else {
                $messages[] = "<div class='error'>⚠️ فشل إنشاء السمة $slug: " . $attribute_id->get_error_message() . "</div>";
                error_log("⚠️ فشل إنشاء السمة $slug: " . $attribute_id->get_error_message());
            }
        }
    }

    // تجميع المنتجات بناءً على مفتاح الباركود
    $grouped_products = [];
    $processed_product_ids = [];
    foreach ($products as $product) {
        $product_id = intval($product['ProductID'] ?? 0);
        if (in_array($product_id, $processed_product_ids, true)) {
            $messages[] = "<div class='notice'>ℹ️ تخطي المنتج ID: $product_id لأنه تمت معالجته مسبقًا</div>";
            error_log("ℹ️ تخطي المنتج ID: $product_id لأنه تمت معالجته مسبقًا");
            continue;
        }
        $processed_product_ids[] = $product_id;
        // لا نحتاج لجلب التفاصيل هنا، بل نعتمد على البيانات الموجودة في $product
        $main_product = $product;
        $barcode = trim(sanitize_text_field($main_product['BarCode'] ?? ''));
        if (empty($barcode)) {
            $messages[] = "<div class='error'>⚠️ الباركود فارغ للمنتج ID: $product_id</div>";
            error_log("⚠️ الباركود فارغ للمنتج ID: $product_id");
            continue;
        }
        // جلب تفاصيل المنتج لتحديد نوعه (بسيط/متغير)
        $product_details_url = "http://78.89.159.126:9393/TheOneAPIDarsh/api/Product/GetProductById?ProductId=$product_id";
        $product_details = aps_fetch_api_data($product_details_url);
        if ($product_details === false || empty($product_details)) {
            $messages[] = "<div class='error'>⚠️ فشل جلب تفاصيل المنتج ID: $product_id</div>";
            error_log("⚠️ فشل جلب تفاصيل المنتج ID: $product_id");
            continue;
        }
        $main_product = $product_details[0];

        // تحديد ما إذا كان المنتج متغيرًا بناءً على وجود Product_ColorsSizes
        $is_variable_by_colors_sizes = !empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes']);

        // إذا كان المنتج متغيرًا، نستخدم مفتاح الباركود المشترك (للتجميع)
        if ($is_variable_by_colors_sizes) {
            $key = aps_extract_barcode_key($barcode);
        } else {
            // إذا كان بسيطًا، نستخدم الباركود الكامل كمفتاح (لعدم التجميع)
            $key = $barcode;
        }

        $grouped_products[$key][] = $main_product;
        error_log("ℹ️ تجميع المنتج: ProductID=$product_id, Barcode=$barcode, Key=$key");
    }

    // معالجة المنتجات المتغيرة من خلال group (أكثر من عنصر لنفس المفتاح)
    foreach ($grouped_products as $key => $group) {
        if (empty($group)) continue;
        $main_product = $group[0];
        $is_variable = count($group) > 1;
        $sku = trim(sanitize_text_field($key));

        if ($is_variable) {
            if (in_array($sku, $processed_skus, true)) {
                $messages[] = "<div class='notice'>ℹ️ SKU $sku تمت معالجته مسبقًا كمنتج متغير، تخطي</div>";
                error_log("ℹ️ SKU $sku تمت معالجته مسبقًا كمنتج متغير، تخطي");
                continue;
            }

            $existing_product_id = wc_get_product_id_by_sku($sku);
            if (!$existing_product_id) {
                $existing_product_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product')",
                    $sku
                ));
            }

            if ($existing_product_id) {
                aps_update_variable_product($existing_product_id, $group, $messages, $category_mapping);
                $messages[] = "<div class='success'>✅ تم تحديث المنتج المتغير SKU: $sku</div>";
                error_log("✅ تم تحديث المنتج المتغير SKU: $sku");
            } else {
                aps_create_grouped_product($sku, $group, $messages, $category_mapping);
                $messages[] = "<div class='success'>✅ تم إنشاء المنتج المتغير SKU: $sku</div>";
                error_log("✅ تم إنشاء المنتج المتغير SKU: $sku");
            }
            $imported_skus[] = $sku;
            $processed_skus[] = $sku;
        }
    }

    // معالجة المنتجات البسيطة أو المتغيرة من Product_ColorsSizes
    foreach ($grouped_products as $key => $group) {
        if (empty($group)) continue;

        $main_product     = $group[0];
        $is_variable      = count($group) > 1;
        $has_colors_sizes = !empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes']);
        $sku              = trim(sanitize_text_field($main_product['BarCode'] ?? $key));

        // لو المنتج مش متغير عن طريق group
        if (!$is_variable) {
            if (in_array($sku, $processed_skus, true)) {
                $messages[] = "<div class='notice'>ℹ️ SKU $sku تمت معالجته مسبقًا، تخطي</div>";
                error_log("ℹ️ SKU $sku تمت معالجته مسبقًا، تخطي");
                continue;
            }

            $existing_product_id = wc_get_product_id_by_sku($sku);
            if (!$existing_product_id) {
                $existing_product_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product')",
                    $sku
                ));
            }

            $existing_variation_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product_variation')",
                $sku
            ));

            if ($existing_variation_id) {
                $messages[] = "<div class='notice'>ℹ️ SKU $sku موجود كمتغير في منتج آخر، تخطي</div>";
                error_log("ℹ️ SKU $sku موجود كمتغير في منتج آخر، تخطي");
                continue;
            }

            // لو عنده Product_ColorsSizes يبقى منتج متغير حتى لو جاي كسطر واحد
            if ($has_colors_sizes) {
                if ($existing_product_id) {
                    aps_update_variable_product($existing_product_id, [$main_product], $messages, $category_mapping);
                    $messages[] = "<div class='success'>✅ تم تحديث المنتج المتغير (من Product_ColorsSizes) SKU: $sku</div>";
                    error_log("✅ تم تحديث المنتج المتغير (من Product_ColorsSizes) SKU: $sku");
                } else {
                    aps_create_grouped_product($sku, [$main_product], $messages, $category_mapping);
                    $messages[] = "<div class='success'>✅ تم إنشاء المنتج المتغير (من Product_ColorsSizes) SKU: $sku</div>";
                    error_log("✅ تم إنشاء المنتج المتغير (من Product_ColorsSizes) SKU: $sku");
                }
            } else {
                // منتج بسيط عادي
                if ($existing_product_id) {
                    aps_update_simple_product($existing_product_id, $group, $messages, $category_mapping);
                    $messages[] = "<div class='success'>✅ تم تحديث المنتج البسيط SKU: $sku</div>";
                    error_log("✅ تم تحديث المنتج البسيط SKU: $sku");
                } else {
                    aps_create_grouped_product($sku, $group, $messages, $category_mapping);
                    $messages[] = "<div class='success'>✅ تم إنشاء المنتج البسيط SKU: $sku</div>";
                    error_log("✅ تم إنشاء المنتج البسيط SKU: $sku");
                }
            }

            $imported_skus[]  = $sku;
            $processed_skus[] = $sku;
        }
    }

    // إزالة منطق الحذف وعرض الرسائل من هنا، سيتم التعامل معها في دالة المزامنة الرئيسية الجديدة
    return ['imported_skus' => $imported_skus, 'messages' => $messages];
}

/**
 * بدء مزامنة المنتجات التلقائية
 */
function aps_start_auto_sync($api_url = '', $category_id = 0, $page_size = 100)
{
    wp_clear_scheduled_hook('aps_auto_sync_event');

    // جدولة الحدث الدوري
    if (!wp_next_scheduled('aps_auto_sync_event')) {
        wp_schedule_event(time(), 'hourly', 'aps_auto_sync_event', [false, $page_size]);
    }

    $sync_state = [
        'base_api_url' => '', // لم يعد يستخدم
        'category_id' => 0, // لم يعد يستخدم
        'current_page' => 1,
        'page_size' => intval($page_size),
        'status' => 'running',
        'last_processed' => 0
    ];
    update_option('aps_sync_state', $sync_state);

    // لا نستدعيها مباشرة هنا، بل نعتمد على الحدث الدوري
    error_log("✅ بدأت المزامنة التلقائية: حجم=$page_size");
}

add_action('aps_auto_sync_event', 'aps_full_sync_process', 10, 2);

/**
 * إيقاف المزامنة التلقائية
 */
function aps_stop_auto_sync()
{
    $sync_state = get_option('aps_sync_state', false);
    if ($sync_state && $sync_state['status'] === 'running') {
        $sync_state['status'] = 'stopped';
        update_option('aps_sync_state', $sync_state);
        wp_clear_scheduled_hook('aps_auto_sync_event');
        error_log("🛑 توقفت المزامنة التلقائية.");
    }
}

/**
 * عرض حالة المزامنة
 */
function aps_get_sync_status()
{
    $sync_state = get_option('aps_sync_state', false);
    if (!$sync_state) {
        return "مفيش مزامنة شغالة.";
    }

    $status = $sync_state['status'];
    $current_page = $sync_state['current_page'];
    $last_processed = $sync_state['last_processed'] ? date('Y-m-d H:i:s', $sync_state['last_processed']) : 'غير معروف';

    if ($status == 'running') {
        return "المزامنة شغالة - الصفحة $current_page آخر معالجة: $last_processed";
    } elseif ($status == 'completed') {
        return "المزامنة خلّصت في: $last_processed";
    } elseif ($status == 'error') {
        return "حصل خطأ في المزامنة، آخر معالجة: $last_processed";
    } elseif ($status == 'stopped') {
        return "المزامنة توقفت، آخر معالجة: $last_processed";
    }
}

/**
 * إنشاء منتج جديد بناءً على مجموعة (متغير أو بسيط)
 */
function aps_create_grouped_product($sku, $group, &$messages, $category_mapping)
{
    $main_product = $group[0];
    $has_colors_sizes = !empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes']);
    $is_variable = (count($group) > 1) || $has_colors_sizes;

    $extracted = aps_extract_name_and_color($main_product['ProductArName'] ?? '');
    $product_name = $extracted['name'];

    $regular_price = floatval($main_product['Price'] ?? 0);
    $sale_price = floatval($main_product['SalePrice'] ?? $main_product['PriceAfterDiscount'] ?? 0);
    $final_price = $sale_price > 0 && $sale_price < $regular_price ? $sale_price : $regular_price;

    if ($regular_price <= 0) {
        $regular_price = 0.01;
        $final_price = 0.01;
        $messages[] = "<div class='notice'>ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku</div>";
        error_log("ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku");
    }

    $post_data = [
        'post_title' => $product_name,
        'post_content' => sanitize_text_field($main_product['DescriptionArName'] ?? ''),
        'post_status' => 'publish',
        'post_type' => 'product',
        'meta_input' => [
            '_sku'              => $sku,
            '_regular_price'    => $regular_price,
            '_price'            => $final_price,
            '_sale_price'       => $sale_price > 0 && $sale_price < $regular_price ? $sale_price : '',
            // ✅ هنا نخزن ProductID الخاص بالـ API
            '_product_id'       => intval($main_product['ProductID'] ?? 0),
            '_category_id'      => intval($main_product['CategoryId'] ?? 0),
            '_category_ar_name' => sanitize_text_field($main_product['CategoryArName'] ?? ''),
            '_brand_id'         => sanitize_text_field($main_product['BrandID'] ?? ''),
            '_brand_ar_name'    => sanitize_text_field($main_product['BrandArName'] ?? ''),
            '_country_id'       => intval($main_product['CountryID'] ?? 0),
            '_country_ar_name'  => sanitize_text_field($main_product['CountryArName'] ?? ''),
            '_pattern_id'       => intval($main_product['PatternId'] ?? 0),
            '_pattern_ar_name'  => sanitize_text_field($main_product['PatternArName'] ?? ''),
            '_season_id'        => intval($main_product['SeasonID'] ?? 0),
            '_season_ar_name'   => sanitize_text_field($main_product['SeasonArName'] ?? ''),
        ]
    ];

    if (!$is_variable) {
        $stock_quantity = intval($main_product['StockQuantity'] ?? 0);
        $post_data['meta_input']['_manage_stock']   = 'yes';
        $post_data['meta_input']['_stock']          = $stock_quantity;
        $post_data['meta_input']['_last_api_stock'] = $stock_quantity;
        $post_data['meta_input']['_stock_status']   = $stock_quantity > 0 ? 'instock' : 'outofstock';
    } else {
        $post_data['meta_input']['_manage_stock'] = 'no';
        if ($has_colors_sizes) {
            $post_data['meta_input']['_stock_status'] = aps_determine_stock_status($main_product);
        } else {
            $post_data['meta_input']['_stock_status'] = aps_determine_stock_status_from_group($group);
        }
    }

    $post_id = wp_insert_post($post_data);
    if (is_wp_error($post_id)) {
        $messages[] = "<div class='error'>⚠️ فشل إنشاء المنتج SKU: $sku: " . esc_html($post_id->get_error_message()) . "</div>";
        error_log("⚠️ فشل إنشاء المنتج SKU: $sku: " . $post_id->get_error_message());
        return;
    }

    wp_set_object_terms($post_id, $is_variable ? 'variable' : 'simple', 'product_type');

    $category_id = intval($main_product['CategoryId'] ?? 0);
    if (isset($category_mapping[$category_id])) {
        wp_set_object_terms($post_id, $category_mapping[$category_id], 'product_cat');
    } else {
        $category_term_id = wp_create_category('منتجات عامة');
        wp_set_object_terms($post_id, $category_term_id, 'product_cat');
        $messages[] = "<div class='notice'>ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku</div>";
        error_log("ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku");
    }

    $added_images = [];

    $image_url = esc_url_raw($main_product['ProductcImage'] ?? '');
    if (!empty($image_url) && !in_array(aps_standardize_image_url($image_url), $added_images, true)) {
        $thumbnail_id = aps_set_product_thumbnail($post_id, $image_url);
        if ($thumbnail_id) {
            $added_images[] = aps_standardize_image_url($image_url);
        }
    } else {
        $default_image_url = 'http://test.theonesystemco.com/wp-content/uploads/2025/04/download.png';
        $thumbnail_id = aps_set_product_thumbnail($post_id, $default_image_url);
        if ($thumbnail_id) {
            $added_images[] = aps_standardize_image_url($default_image_url);
        }
    }

    $images = $main_product['Product_Images'] ?? [];
    foreach ($images as $image) {
        $img_url = esc_url_raw($image['ImagePath'] ?? '');
        if (!empty($img_url) && !in_array(aps_standardize_image_url($img_url), $added_images, true)) {
            aps_add_image_to_gallery($post_id, $img_url);
            $added_images[] = aps_standardize_image_url($img_url);
        }
    }

    if (count($group) > 1) {
        foreach ($group as $variant) {
            $variant_image = esc_url_raw($variant['ProductcImage'] ?? '');
            if (!empty($variant_image) && !in_array(aps_standardize_image_url($variant_image), $added_images, true)) {
                aps_add_image_to_gallery($post_id, $variant_image);
                $added_images[] = aps_standardize_image_url($variant_image);
            }
        }
    }

    if ($is_variable) {
        if ($has_colors_sizes) {
            aps_setup_color_size_attributes_on_parent($post_id, $main_product);
            aps_process_product_variations($post_id, $main_product, $messages);
        } else {
            $colors = [];
            foreach ($group as $variant) {
                $extracted_var = aps_extract_name_and_color($variant['ProductArName'] ?? '');
                $color = $extracted_var['color'];
                if (!empty($color) && !in_array($color, $colors, true)) {
                    $colors[] = $color;
                }
            }

            $attributes = [];
            if (!empty($colors)) {
                $attributes['pa_color'] = [
                    'name'         => 'pa_color',
                    'value'        => '',
                    'position'     => 0,
                    'is_visible'   => 1,
                    'is_variation' => 1,
                    'is_taxonomy'  => 1,
                    'options'      => []
                ];
                foreach ($colors as $color) {
                    $color_slug = sanitize_title($color);
                    $term = get_term_by('slug', $color_slug, 'pa_color');
                    if (!$term) {
                        $term = wp_insert_term($color, 'pa_color', ['slug' => $color_slug]);
                        if (!is_wp_error($term)) {
                            $term = get_term($term['term_id'], 'pa_color');
                        }
                    }
                    if ($term && !is_wp_error($term)) {
                        $attributes['pa_color']['options'][] = $term->slug;
                        wp_set_object_terms($post_id, $term->term_id, 'pa_color', true);
                    }
                }
            }
            update_post_meta($post_id, '_product_attributes', $attributes);
            aps_process_grouped_variations($post_id, $group, $messages);
        }
    } else {
        update_post_meta($post_id, '_product_attributes', []);
    }

    $messages[] = "<div class='success'>✅ تم إنشاء المنتج " . ($is_variable ? 'المتغير' : 'البسيط') . " SKU: $sku</div>";
    error_log("✅ تم إنشاء المنتج " . ($is_variable ? 'المتغير' : 'البسيط') . " SKU: $sku");
}

/**
 * تحديث منتج موجود متغير
 */
function aps_update_variable_product($product_id, $group, &$messages, $category_mapping)
{
    global $wpdb;
    $main_product      = $group[0];
    $has_colors_sizes  = !empty($main_product['Product_ColorsSizes']) && is_array($main_product['Product_ColorsSizes']);

    $extracted     = aps_extract_name_and_color($main_product['ProductArName'] ?? '');
    $product_name  = $extracted['name'];
    $sku           = sanitize_text_field(aps_extract_barcode_key($main_product['BarCode'] ?? ''));

    $regular_price = floatval($main_product['Price'] ?? 0);
    $sale_price    = floatval($main_product['SalePrice'] ?? $main_product['PriceAfterDiscount'] ?? 0);
    $final_price   = $sale_price > 0 && $sale_price < $regular_price ? $sale_price : $regular_price;

    if ($regular_price <= 0) {
        $regular_price = 0.01;
        $final_price   = 0.01;
        $messages[]    = "<div class='notice'>ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku</div>";
        error_log("ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku");
    }

    $existing_product      = wc_get_product($product_id);
    $current_title         = $existing_product->get_title();
    $current_description   = $existing_product->get_description();
    $current_price         = floatval($existing_product->get_regular_price());
    $current_sale_price    = floatval($existing_product->get_sale_price() ?: 0);
    $current_sku           = $existing_product->get_sku();
    $current_product_type  = $existing_product->get_type();

    if ($current_product_type !== 'variable') {
        wp_set_object_terms($product_id, 'variable', 'product_type');
        $messages[] = "<div class='notice'>ℹ️ تم تحويل المنتج SKU: $sku من $current_product_type إلى متغير</div>";
        error_log("ℹ️ تم تحويل المنتج SKU: $sku من $current_product_type إلى متغير");
    }

    $needs_product_update = (
        $current_title       != $product_name ||
        $current_description != sanitize_text_field($main_product['DescriptionArName'] ?? '') ||
        abs($current_price - $regular_price) > 0.0001 ||
        abs($current_sale_price - ($sale_price > 0 && $sale_price < $regular_price ? $sale_price : 0)) > 0.0001 ||
        $current_sku         != $sku
    );

    if ($needs_product_update) {
        $post_data = [
            'ID'           => $product_id,
            'post_title'   => $product_name,
            'post_content' => sanitize_text_field($main_product['DescriptionArName'] ?? ''),
        ];
        $updated = wp_update_post($post_data);
        if (is_wp_error($updated)) {
            $messages[] = "<div class='error'>⚠️ فشل تحديث المنتج المتغير SKU: $sku: " . esc_html($updated->get_error_message()) . "</div>";
            error_log("⚠️ فشل تحديث المنتج المتغير SKU: $sku: " . $updated->get_error_message());
            return;
        }
        $messages[] = "<div class='success'>✅ تم تحديث المنتج المتغير SKU: $sku</div>";
        error_log("✅ تم تحديث المنتج المتغير SKU: $sku");
    } else {
        $messages[] = "<div class='notice'>ℹ️ المنتج المتغير SKU: $sku لا يحتاج تحديث في البيانات الأساسية</div>";
        error_log("ℹ️ المنتج المتغير SKU: $sku لا يحتاج تحديث في البيانات الأساسية");
    }

    update_post_meta($product_id, '_sku', $sku);
    update_post_meta($product_id, '_regular_price', $regular_price);
    update_post_meta($product_id, '_price', $final_price);
    update_post_meta($product_id, '_sale_price', $sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
    // ✅ نخزن ID الـ API كرقم
    update_post_meta($product_id, '_product_id', intval($main_product['ProductID'] ?? 0));
    update_post_meta($product_id, '_category_id', intval($main_product['CategoryId'] ?? 0));
    update_post_meta($product_id, '_category_ar_name', sanitize_text_field($main_product['CategoryArName'] ?? ''));
    update_post_meta($product_id, '_brand_id', sanitize_text_field($main_product['BrandID'] ?? ''));
    update_post_meta($product_id, '_brand_ar_name', sanitize_text_field($main_product['BrandArName'] ?? ''));
    update_post_meta($product_id, '_country_id', intval($main_product['CountryID'] ?? 0));
    update_post_meta($product_id, '_country_ar_name', sanitize_text_field($main_product['CountryArName'] ?? ''));
    update_post_meta($product_id, '_pattern_id', intval($main_product['PatternId'] ?? 0));
    update_post_meta($product_id, '_pattern_ar_name', sanitize_text_field($main_product['PatternArName'] ?? ''));
    update_post_meta($product_id, '_season_id', intval($main_product['SeasonID'] ?? 0));
    update_post_meta($product_id, '_season_ar_name', sanitize_text_field($main_product['SeasonArName'] ?? ''));

    update_post_meta($product_id, '_manage_stock', 'no');
    if ($has_colors_sizes) {
        update_post_meta($product_id, '_stock_status', aps_determine_stock_status($main_product));
    } else {
        update_post_meta($product_id, '_stock_status', aps_determine_stock_status_from_group($group));
    }

    $added_images = [];

    $image_url = esc_url_raw($main_product['ProductcImage'] ?? '');
    if (!empty($image_url) && !in_array(aps_standardize_image_url($image_url), $added_images, true)) {
        $thumbnail_id = aps_set_product_thumbnail($product_id, $image_url);
        if ($thumbnail_id) {
            $added_images[] = aps_standardize_image_url($image_url);
        }
    }

    $images = $main_product['Product_Images'] ?? [];
    foreach ($images as $image) {
        $img_url = esc_url_raw($image['ImagePath'] ?? '');
        if (!empty($img_url) && !in_array(aps_standardize_image_url($img_url), $added_images, true)) {
            aps_add_image_to_gallery($product_id, $img_url);
            $added_images[] = aps_standardize_image_url($img_url);
        }
    }

    foreach ($group as $variant) {
        $variant_image = esc_url_raw($variant['ProductcImage'] ?? '');
        if (!empty($variant_image) && !in_array(aps_standardize_image_url($variant_image), $added_images, true)) {
            aps_add_image_to_gallery($product_id, $variant_image);
            $added_images[] = aps_standardize_image_url($variant_image);
        }
    }

    if ($has_colors_sizes) {
        aps_setup_color_size_attributes_on_parent($product_id, $main_product);
        aps_process_product_variations($product_id, $main_product, $messages);
    } else {
        $colors = [];
        foreach ($group as $variant) {
            $extracted_var = aps_extract_name_and_color($variant['ProductArName'] ?? '');
            $color = $extracted_var['color'];
            if (!empty($color) && !in_array($color, $colors, true)) {
                $colors[] = $color;
            }
        }

        $attributes = [];
        if (!empty($colors)) {
            $attributes['pa_color'] = [
                'name'         => 'pa_color',
                'value'        => '',
                'position'     => 0,
                'is_visible'   => 1,
                'is_variation' => 1,
                'is_taxonomy'  => 1,
                'options'      => []
            ];
            foreach ($colors as $color) {
                $color_slug = sanitize_title($color);
                $term = get_term_by('slug', $color_slug, 'pa_color');
                if (!$term) {
                    $term = wp_insert_term($color, 'pa_color', ['slug' => $color_slug]);
                    if (!is_wp_error($term)) {
                        $term = get_term($term['term_id'], 'pa_color');
                    }
                }
                if ($term && !is_wp_error($term)) {
                    $attributes['pa_color']['options'][] = $term->slug;
                    wp_set_object_terms($product_id, $term->term_id, 'pa_color', true);
                }
            }
        }
        update_post_meta($product_id, '_product_attributes', $attributes);

        aps_process_grouped_variations($product_id, $group, $messages);
    }

    $category_id = intval($main_product['CategoryId'] ?? 0);
    if (isset($category_mapping[$category_id])) {
        wp_set_object_terms($product_id, $category_mapping[$category_id], 'product_cat');
    } else {
        $category_term_id = wp_create_category('منتجات عامة');
        wp_set_object_terms($product_id, $category_term_id, 'product_cat');
        $messages[] = "<div class='notice'>ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku</div>";
        error_log("ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku");
    }
}

/**
 * تحديث منتج موجود بسيط
 */
function aps_update_simple_product($product_id, $group, &$messages, $category_mapping)
{
    $main_product = $group[0];
    $extracted = aps_extract_name_and_color($main_product['ProductArName'] ?? '');
    $product_name = $extracted['name'];
    $sku = sanitize_text_field($main_product['BarCode'] ?? '');

    $regular_price = floatval($main_product['Price'] ?? 0);
    $sale_price = floatval($main_product['SalePrice'] ?? $main_product['PriceAfterDiscount'] ?? 0);
    $final_price = $sale_price > 0 && $sale_price < $regular_price ? $sale_price : $regular_price;

    if ($regular_price <= 0) {
        $regular_price = 0.01;
        $final_price = 0.01;
        $messages[] = "<div class='notice'>ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku</div>";
        error_log("ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمنتج SKU: $sku");
    }

    $existing_product = wc_get_product($product_id);
    $current_title = $existing_product->get_title();
    $current_description = $existing_product->get_description();
    $current_price = floatval($existing_product->get_regular_price());
    $current_sale_price = floatval($existing_product->get_sale_price() ?: 0);
    $current_sku = $existing_product->get_sku();
    $current_product_type = $existing_product->get_type();

    if ($current_product_type === 'variable') {
        $existing_variations = wc_get_products([
            'post_type' => 'product_variation',
            'post_parent' => $product_id,
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);
        foreach ($existing_variations as $variation_id) {
            wp_delete_post($variation_id, true);
            $messages[] = "<div class='notice'>🗑️ تم حذف متغير قديم ID: $variation_id لتحويل المنتج إلى بسيط SKU: $sku</div>";
            error_log("🗑️ تم حذف متغير قديم ID: $variation_id لتحويل المنتج إلى بسيط SKU: $sku");
        }
        update_post_meta($product_id, '_product_attributes', []);
        wp_set_object_terms($product_id, 'simple', 'product_type');
        $messages[] = "<div class='notice'>ℹ️ تم تحويل المنتج SKU: $sku من متغير إلى بسيط</div>";
        error_log("ℹ️ تم تحويل المنتج SKU: $sku من متغير إلى بسيط");
    }

    $needs_product_update = (
        $current_title != $product_name ||
        $current_description != sanitize_text_field($main_product['DescriptionArName'] ?? '') ||
        abs($current_price - $regular_price) > 0.0001 ||
        abs($current_sale_price - ($sale_price > 0 && $sale_price < $regular_price ? $sale_price : 0)) > 0.0001 ||
        $current_sku != $sku
    );

    if ($needs_product_update) {
        $post_data = [
            'ID' => $product_id,
            'post_title' => $product_name,
            'post_content' => sanitize_text_field($main_product['DescriptionArName'] ?? ''),
        ];
        $updated = wp_update_post($post_data);
        if (is_wp_error($updated)) {
            $messages[] = "<div class='error'>⚠️ فشل تحديث المنتج البسيط SKU: $sku: " . esc_html($updated->get_error_message()) . "</div>";
            error_log("⚠️ فشل تحديث المنتج البسيط SKU: $sku: " . $updated->get_error_message());
            return;
        }
        $messages[] = "<div class='success'>✅ تم تحديث المنتج البسيط SKU: $sku</div>";
        error_log("✅ تم تحديث المنتج البسيط SKU: $sku");
    } else {
        $messages[] = "<div class='notice'>ℹ️ المنتج البسيط SKU: $sku لا يحتاج تحديث</div>";
        error_log("ℹ️ المنتج البسيط SKU: $sku لا يحتاج تحديث");
    }

    update_post_meta($product_id, '_sku', $sku);
    update_post_meta($product_id, '_regular_price', $regular_price);
    update_post_meta($product_id, '_price', $final_price);
    update_post_meta($product_id, '_sale_price', $sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
    // ✅ نخزن ProductID بتاع الـ API كـ int
    update_post_meta($product_id, '_product_id', intval($main_product['ProductID'] ?? 0));
    update_post_meta($product_id, '_category_id', intval($main_product['CategoryId'] ?? 0));
    update_post_meta($product_id, '_category_ar_name', sanitize_text_field($main_product['CategoryArName'] ?? ''));
    update_post_meta($product_id, '_brand_id', sanitize_text_field($main_product['BrandID'] ?? ''));
    update_post_meta($product_id, '_brand_ar_name', sanitize_text_field($main_product['BrandArName'] ?? ''));
    update_post_meta($product_id, '_country_id', intval($main_product['CountryID'] ?? 0));
    update_post_meta($product_id, '_country_ar_name', sanitize_text_field($main_product['CountryArName'] ?? ''));
    update_post_meta($product_id, '_pattern_id', intval($main_product['PatternId'] ?? 0));
    update_post_meta($product_id, '_pattern_ar_name', sanitize_text_field($main_product['PatternArName'] ?? ''));
    update_post_meta($product_id, '_season_id', intval($main_product['SeasonID'] ?? 0));
    update_post_meta($product_id, '_season_ar_name', sanitize_text_field($main_product['SeasonArName'] ?? ''));

    $stock_quantity = intval($main_product['StockQuantity'] ?? 0);
    $current_stock = (int) get_post_meta($product_id, '_stock', true);
    $last_api_stock = (int) get_post_meta($product_id, '_last_api_stock', true);

    $is_first_update = ($last_api_stock === 0 && $current_stock > 0);
    $final_stock = $is_first_update ? $current_stock : ($current_stock + ($stock_quantity - $last_api_stock));
    if ($final_stock < 0) {
        $final_stock = 0;
        $messages[] = "<div class='success'>⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$sku</div>";
        error_log("⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$sku");
    }

    update_post_meta($product_id, '_manage_stock', 'yes');
    update_post_meta($product_id, '_stock', $final_stock);
    update_post_meta($product_id, '_last_api_stock', $stock_quantity);
    update_post_meta($product_id, '_stock_status', $final_stock > 0 ? 'instock' : 'outofstock');
    update_post_meta($product_id, '_product_attributes', []);

    $category_id = intval($main_product['CategoryId'] ?? 0);
    if (isset($category_mapping[$category_id])) {
        wp_set_object_terms($product_id, $category_mapping[$category_id], 'product_cat');
    } else {
        $category_term_id = wp_create_category('منتجات عامة');
        wp_set_object_terms($product_id, $category_term_id, 'product_cat');
        $messages[] = "<div class='notice'>ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku</div>";
        error_log("ℹ️ استخدام تصنيف افتراضي: منتجات عامة للمنتج: $sku");
    }

    $added_images = [];
    $image_url = esc_url_raw($main_product['ProductcImage'] ?? '');
    if (!empty($image_url) && !in_array(aps_standardize_image_url($image_url), $added_images, true)) {
        $thumbnail_id = aps_set_product_thumbnail($product_id, $image_url);
        if ($thumbnail_id) {
            $added_images[] = aps_standardize_image_url($image_url);
        }
    } else {
        $default_image_url = 'http://test.theonesystemco.com/wp-content/uploads/2025/04/download.png';
        $thumbnail_id = aps_set_product_thumbnail($product_id, $default_image_url);
        if ($thumbnail_id) {
            $added_images[] = aps_standardize_image_url($default_image_url);
        }
    }

    $images = $main_product['Product_Images'] ?? [];
    foreach ($images as $image) {
        $img_url = esc_url_raw($image['ImagePath'] ?? '');
        if (!empty($img_url) && !in_array($img_url, $added_images, true)) {
            aps_add_image_to_gallery($product_id, $img_url);
            $added_images[] = $img_url;
        }
    }
}

/**
 * دالة جديدة لتحديد stock_status من المجموعة
 */
function aps_determine_stock_status_from_group($group)
{
    foreach ($group as $variant) {
        if (intval($variant['StockQuantity'] ?? 0) > 0) return 'instock';
    }
    return 'outofstock';
}

/**
 * معالجة المتغيرات للـ group (باستخدام الباركود كـ SKU للمتغير)
 */
function aps_process_grouped_variations($product_id, $group, &$messages)
{
    $parent_sku = get_post_meta($product_id, '_sku', true);

    $existing_variations = wc_get_products([
        'post_type' => 'product_variation',
        'post_parent' => $product_id,
        'posts_per_page' => -1,
        'fields' => 'ids',
    ]);

    $existing_variation_data = [];
    foreach ($existing_variations as $variation_id) {
        $var_sku = get_post_meta($variation_id, '_sku', true);
        if ($var_sku) {
            $existing_variation_data[$var_sku] = [
                'id' => $variation_id,
                'color' => get_post_meta($variation_id, '_color_ar_name', true)
            ];
        }
    }

    $used_variation_skus = [];
    foreach ($group as $index => $variant) {
        $extracted = aps_extract_name_and_color($variant['ProductArName'] ?? '');
        $color_ar_name = sanitize_text_field($extracted['color']);
        $stock_quantity = intval($variant['StockQuantity'] ?? 0);
        $barcode = sanitize_text_field($variant['BarCode'] ?? '');
        $regular_price = floatval($variant['Price'] ?? 0);
        $sale_price = floatval($variant['SalePrice'] ?? $variant['PriceAfterDiscount'] ?? 0);
        $final_price = $sale_price > 0 && $sale_price < $regular_price ? $sale_price : $regular_price;

        if (empty($color_ar_name) || empty($barcode)) {
            $messages[] = "<div class='error'>⚠️ تخطي متغير بسبب بيانات غير صالحة: Color: $color_ar_name, Barcode: $barcode</div>";
            error_log("⚠️ تخطي متغير بسبب بيانات غير صالحة: Color: $color_ar_name, Barcode: $barcode");
            continue;
        }

        $variation_sku = $barcode;

        if (in_array($variation_sku, $used_variation_skus, true)) {
            $messages[] = "<div class='notice'>ℹ️ تخطي متغير مكرر: SKU: $variation_sku</div>";
            error_log("ℹ️ تخطي متغير مكرر: SKU: $variation_sku");
            continue;
        }

        if ($variation_sku === $parent_sku) {
            $messages[] = "<div class='error'>⚠️ SKU المتغير $variation_sku يتطابق مع SKU المنتج الرئيسي، تخطي</div>";
            error_log("⚠️ SKU المتغير $variation_sku يتطابق مع SKU المنتج الرئيسي، تخطي");
            continue;
        }

        $existing_product_id = wc_get_product_id_by_sku($variation_sku);
        if ($existing_product_id && $existing_product_id != $product_id) {
            $messages[] = "<div class='error'>⚠️ SKU المتغير $variation_sku موجود في منتج آخر ID: تخطي</div>";
            error_log("⚠️ SKU المتغير $variation_sku موجود في منتج آخر ID: تخطي");
            continue;
        }

        if ($regular_price <= 0) {
            $regular_price = 0.01;
            $final_price = 0.01;
            $messages[] = "<div class='notice'>ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمتغير SKU: $variation_sku</div>";
            error_log("ℹ️ السعر غير صالح (0)، تم تعيينه إلى 0.01 للمتغير SKU: $variation_sku");
        }

        error_log("ℹ️ معالجة المتغير: ProductID={$variant['ProductID']}, Barcode=$barcode, Color=$color_ar_name, SKU=$variation_sku");

        if (isset($existing_variation_data[$variation_sku])) {
            $variation_id = $existing_variation_data[$variation_sku]['id'];
            $variation = new WC_Product_Variation($variation_id);
            if (!$variation) {
                $messages[] = "<div class='error'>⚠️ فشل جلب المتغير SKU: $variation_sku</div>";
                error_log("⚠️ فشل جلب المتغير SKU: $variation_sku");
                continue;
            }

            $current_price = floatval($variation->get_regular_price());
            $current_stock = (int) $variation->get_stock_quantity();
            $current_color = get_post_meta($variation_id, '_color_ar_name', true);
            $last_api_stock = (int) get_post_meta($variation_id, '_last_api_stock', true);

            $is_first_update = ($last_api_stock === 0 && $current_stock > 0);
            $final_stock = $is_first_update ? $current_stock : ($current_stock + ($stock_quantity - $last_api_stock));
            if ($final_stock < 0) {
                $final_stock = 0;
                $messages[] = "<div class='success'>⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$variation_sku</div>";
                error_log("⚠️ الكمية النهائية سالبة، تم تعديلها إلى 0: SKU=$variation_sku");
            }

            $needs_update = (
                abs($current_price - $regular_price) > 0.0001 ||
                $current_stock != $final_stock ||
                $current_color != $color_ar_name
            );

            if ($needs_update) {
                $variation_attributes = [
                    'attribute_pa_color' => sanitize_title($color_ar_name),
                ];
                $variation->set_attributes($variation_attributes);
                $variation->set_sku($variation_sku);
                $variation->set_regular_price($regular_price);
                $variation->set_sale_price($sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
                $variation->set_price($final_price);
                $variation->set_manage_stock(true);
                $variation->set_stock_quantity($final_stock);
                $variation->set_stock_status($final_stock > 0 ? 'instock' : 'outofstock');

                try {
                    $variation->save();
                    update_post_meta($variation_id, '_api_color_id', intval($variant['ColorID'] ?? 0));
                    update_post_meta($variation_id, '_api_size_id', intval($variant['SizeID'] ?? 0));
                    update_post_meta($variation_id, '_last_api_stock', $stock_quantity);
                    update_post_meta($variation_id, '_color_ar_name', $color_ar_name);
                    $messages[] = "<div class='success'>✅ تم تحديث المتغير $color_ar_name (SKU: $variation_sku, Price: $final_price, Stock: $final_stock)</div>";
                    error_log("✅ تم تحديث المتغير $color_ar_name (SKU: $variation_sku, Price: $final_price, Stock: $final_stock)");
                } catch (Exception $e) {
                    $messages[] = "<div class='error'>⚠️ فشل تحديث المتغير SKU: $variation_sku: " . esc_html($e->getMessage()) . "</div>";
                    error_log("⚠️ فشل تحديث المتغير SKU: $variation_sku: " . $e->getMessage());
                }
            } else {
                $messages[] = "<div class='notice'>ℹ️ المتغير $color_ar_name (SKU: $variation_sku) لا يحتاج تحديث</div>";
                error_log("ℹ️ المتغير $color_ar_name (SKU: $variation_sku) لا يحتاج تحديث");
            }
            $used_variation_skus[] = $variation_sku;
            continue;
        }

        $variation_post = [
            'post_title' => "متغير $color_ar_name",
            'post_status' => 'publish',
            'post_parent' => $product_id,
            'post_type' => 'product_variation'
        ];
        $variation_id = wp_insert_post($variation_post);

        if (is_wp_error($variation_id)) {
            $messages[] = "<div class='error'>⚠️ خطأ في إضافة متغير SKU: $variation_sku: " . esc_html($variation_id->get_error_message()) . "</div>";
            error_log("⚠️ خطأ في إضافة متغير SKU: $variation_sku: " . $variation_id->get_error_message());
            continue;
        }

        $variation = new WC_Product_Variation($variation_id);
        $variation_attributes = [
            'attribute_pa_color' => sanitize_title($color_ar_name),
        ];
        $variation->set_attributes($variation_attributes);
        $variation->set_sku($variation_sku);
        $variation->set_regular_price($regular_price);
        $variation->set_sale_price($sale_price > 0 && $sale_price < $regular_price ? $sale_price : '');
        $variation->set_price($final_price);
        $variation->set_manage_stock(true);
        $variation->set_stock_quantity($stock_quantity);
        $variation->set_stock_status($stock_quantity > 0 ? 'instock' : 'outofstock');

        try {
            $variation->save();
            update_post_meta($variation_id, '_api_color_id', intval($variant['ColorID'] ?? 0));
            update_post_meta($variation_id, '_api_size_id', intval($variant['SizeID'] ?? 0));
            update_post_meta($variation_id, '_last_api_stock', $stock_quantity);
            update_post_meta($variation_id, '_color_ar_name', $color_ar_name);
            $messages[] = "<div class='success'>✅ تم إنشاء متغير جديد $color_ar_name (SKU: $variation_sku, Stock: $stock_quantity)</div>";
            error_log("✅ تم إنشاء متغير جديد $color_ar_name (SKU: $variation_sku, Stock: $stock_quantity)");
        } catch (Exception $e) {
            $messages[] = "<div class='error'>⚠️ فشل إضافة المتغير SKU: $variation_sku: " . esc_html($e->getMessage()) . "</div>";
            error_log("⚠️ فشل إضافة المتغير SKU: $variation_sku: " . $e->getMessage());
        }
        $used_variation_skus[] = $variation_sku;
    }

    foreach ($existing_variation_data as $sku => $data) {
        if (!in_array($sku, $used_variation_skus, true)) {
            wp_delete_post($data['id'], true);
            $messages[] = "<div class='notice'>🗑️ تم حذف المتغير القديم $data[color] (SKU: $sku)</div>";
            error_log("🗑️ تم حذف المتغير القديم $data[color] (SKU: $sku)");
        }
    }
}

/**
 * حذف المنتجات غير الموجودة في API.
 */
function aps_delete_products_not_in_api($imported_skus, $category_id = 0)
{
    $args = [
        'post_type' => 'product',
        'posts_per_page' => -1,
        'post_status' => 'publish',
        'meta_query' => [
            [
                'key' => '_sku',
                'compare' => 'EXISTS',
            ]
        ]
    ];

    if ($category_id > 0) {
        $args['meta_query'][] = [
            'key' => '_category_id',
            'value' => $category_id,
            'compare' => '=',
        ];
    }

    $query = new WP_Query($args);

    foreach ($query->posts as $post) {
        $sku = get_post_meta($post->ID, '_sku', true);
        $barcode_key = aps_extract_barcode_key($sku);
        if (!in_array($sku, $imported_skus, true) && !in_array($barcode_key, $imported_skus, true)) {
            wp_delete_post($post->ID, true);
            error_log("🗑️ تم حذف المنتج SKU: $sku لأنه لم يعد موجودًا في API.");
        }
    }
}

/**
 * تحديد حالة المخزون بناءً على المتغيرات أو المخزون الرئيسي.
 */
function aps_determine_stock_status($product)
{
    if (!empty($product['Product_ColorsSizes']) && is_array($product['Product_ColorsSizes'])) {
        foreach ($product['Product_ColorsSizes'] as $variant) {
            $stock_quantity = intval($variant['StockQuantity'] ?? 0);
            if ($stock_quantity > 0) {
                return 'instock';
            }
        }
    }
    $stock_quantity = intval($product['StockQuantity'] ?? 0);
    return $stock_quantity > 0 ? 'instock' : 'outofstock';
}

/**
 * استخراج المفتاح المشترك من الباركود (مثل A-AL10- من A-AL10-B)
 */
function aps_extract_barcode_key($barcode)
{
    if (empty($barcode)) {
        error_log("⚠️ الباركود فارغ، يتم إرجاع سلسلة فارغة");
        return '';
    }
    $parts = explode('-', $barcode);
    error_log("ℹ️ معالجة الباركود: $barcode, الأجزاء: " . print_r($parts, true));
    if (count($parts) >= 3) {
        return $parts[0] . '-' . $parts[1] . '-';
    }
    error_log("ℹ️ الباركود $barcode غير متوقع، يتم إرجاع القيمة كاملة");
    return $barcode;
}

/**
 * استخراج الاسم الموحد واللون من [ProductArName]
 */
function aps_extract_name_and_color($product_name)
{
    if (empty($product_name)) return ['name' => '', 'color' => ''];
    $parts = explode(' - ', $product_name);
    if (count($parts) >= 2) {
        $color = trim(array_pop($parts));
        $name = trim(implode(' - ', $parts));
        return ['name' => $name, 'color' => $color];
    }
    return ['name' => $product_name, 'color' => ''];
}

/**
 * توحيد رابط الصورة بإزالة الرقم المتسلسل من اسم الملف
 */
function aps_standardize_image_url($image_url)
{
    if (empty($image_url)) {
        return '';
    }
    $filename = basename($image_url);
    $standardized_filename = preg_replace('/-\d+(\.jpg|\.jpeg|\.png)$/i', '$1', $filename);
    return str_replace($filename, $standardized_filename, $image_url);
}

/**
 * إضافة الصورة الرئيسية للمنتج مع التحقق من التكرار باستخدام المفتاح الموحد
 */
function aps_set_product_thumbnail($product_id, $image_url)
{
    if (empty($image_url)) {
        error_log("⚠️ رابط الصورة الرئيسية فارغ للمنتج ID: $product_id");
        return false;
    }

    $standardized_image_url = aps_standardize_image_url($image_url);
    $filename = basename($standardized_image_url);

    $existing_attachment = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'meta_query' => [
            [
                'key' => '_wp_attached_file',
                'value' => $filename,
                'compare' => 'LIKE',
            ],
        ],
        'fields' => 'ids',
        'posts_per_page' => 1,
    ]);

    if (!empty($existing_attachment)) {
        $attachment_id = $existing_attachment[0];
        $current_thumbnail_id = get_post_thumbnail_id($product_id);
        if ($current_thumbnail_id == $attachment_id) {
            error_log("ℹ️ الصورة $standardized_image_url موجودة بالفعل كصورة رئيسية للمنتج ID: $product_id تخطي");
            return $attachment_id;
        }
        set_post_thumbnail($product_id, $attachment_id);
        error_log("✅ استخدام الصورة الموجودة $standardized_image_url كصورة رئيسية للمنتج ID: $product_id");
        return $attachment_id;
    }

    $gallery_ids = get_post_meta($product_id, '_product_image_gallery', true);
    $gallery_ids = !empty($gallery_ids) ? explode(',', $gallery_ids) : [];
    foreach ($gallery_ids as $attachment_id) {
        $existing_image_url = wp_get_attachment_url($attachment_id);
        if ($existing_image_url && basename($existing_image_url) === $filename) {
            set_post_thumbnail($product_id, $attachment_id);
            error_log("ℹ️ استخدام صورة المعرض $standardized_image_url كصورة رئيسية للمنتج ID: $product_id");
            return $attachment_id;
        }
    }

    $image_data = wp_remote_get($image_url, ['timeout' => 30, 'sslverify' => false]);
    if (is_wp_error($image_data) || $image_data['response']['code'] !== 200) {
        error_log("⚠️ فشل جلب الصورة الرئيسية $image_url للمنتج ID: $product_id");
        return false;
    }

    $upload = wp_upload_bits($filename, null, $image_data['body']);
    if ($upload['error']) {
        error_log("⚠️ فشل رفع الصورة الرئيسية $standardized_image_url للمنتج ID: $product_id: " . $upload['error']);
        return false;
    }

    $attachment = [
        'post_title' => $filename,
        'post_mime_type' => $image_data['headers']['content-type'],
        'post_content' => '',
        'post_status' => 'inherit'
    ];
    $attachment_id = wp_insert_attachment($attachment, $upload['file'], $product_id);
    if (is_wp_error($attachment_id)) {
        error_log("⚠️ فشل إنشاء مرفق الصورة الرئيسية $standardized_image_url للمنتج ID: $product_id");
        return false;
    }

    require_once(ABSPATH . 'wp-admin/includes/image.php');
    $attach_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
    wp_update_attachment_metadata($attachment_id, $attach_data);

    set_post_thumbnail($product_id, $attachment_id);
    error_log("✅ تم إضافة الصورة الرئيسية $standardized_image_url للمنتج ID: $product_id");
    return $attachment_id;
}

/**
 * إضافة صورة إلى معرض المنتج مع التحقق من التكرار باستخدام المفتاح الموحد
 */
function aps_add_image_to_gallery($product_id, $image_url)
{
    if (empty($image_url)) {
        error_log("⚠️ رابط صورة المعرض فارغ للمنتج ID: $product_id");
        return;
    }

    $standardized_image_url = aps_standardize_image_url($image_url);
    $filename = basename($standardized_image_url);

    $current_thumbnail_id = get_post_thumbnail_id($product_id);
    if ($current_thumbnail_id) {
        $current_thumbnail_url = wp_get_attachment_url($current_thumbnail_id);
        if ($current_thumbnail_url && basename($current_thumbnail_url) === $filename) {
            error_log("ℹ️ الصورة $standardized_image_url موجودة بالفعل كصورة رئيسية للمنتج ID: $product_id تخطي");
            return;
        }
    }

    $existing_attachment = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'meta_query' => [
            [
                'key' => '_wp_attached_file',
                'value' => $filename,
                'compare' => 'LIKE',
            ],
        ],
        'fields' => 'ids',
        'posts_per_page' => 1,
    ]);

    if (!empty($existing_attachment)) {
        $attachment_id = $existing_attachment[0];
        $gallery_ids = get_post_meta($product_id, '_product_image_gallery', true);
        $gallery_ids = !empty($gallery_ids) ? explode(',', $gallery_ids) : [];
        if (in_array($attachment_id, $gallery_ids, true)) {
            error_log("ℹ️ الصورة $standardized_image_url موجودة بالفعل في معرض المنتج ID: $product_id تخطي");
            return;
        }
        $gallery_ids[] = $attachment_id;
        $gallery_ids = array_filter($gallery_ids);
        update_post_meta($product_id, '_product_image_gallery', implode(',', $gallery_ids));
        error_log("✅ استخدام الصورة الموجودة $standardized_image_url في معرض المنتج ID: $product_id");
        return;
    }

    $gallery_ids = get_post_meta($product_id, '_product_image_gallery', true);
    $gallery_ids = !empty($gallery_ids) ? explode(',', $gallery_ids) : [];
    foreach ($gallery_ids as $attachment_id) {
        $existing_image_url = wp_get_attachment_url($attachment_id);
        if ($existing_image_url && basename($existing_image_url) === $filename) {
            error_log("ℹ️ الصورة $standardized_image_url موجودة بالفعل في معرض المنتج ID: $product_id تخطي");
            return;
        }
    }

    $image_data = wp_remote_get($image_url, ['timeout' => 30, 'sslverify' => false]);
    if (is_wp_error($image_data) || $image_data['response']['code'] !== 200) {
        error_log("⚠️ فشل جلب صورة المعرض $image_url للمنتج ID: $product_id");
        return;
    }

    $upload = wp_upload_bits($filename, null, $image_data['body']);
    if ($upload['error']) {
        error_log("⚠️ فشل رفع صورة المعرض $standardized_image_url للمنتج ID: $product_id: " . $upload['error']);
        return;
    }

    $attachment = [
        'post_title' => $filename,
        'post_mime_type' => $image_data['headers']['content-type'],
        'post_content' => '',
        'post_status' => 'inherit'
    ];
    $attachment_id = wp_insert_attachment($attachment, $upload['file'], $product_id);
    if (is_wp_error($attachment_id)) {
        error_log("⚠️ فشل إنشاء مرفق صورة المعرض $standardized_image_url للمنتج ID: $product_id");
        return;
    }

    require_once(ABSPATH . 'wp-admin/includes/image.php');
    $attach_data = wp_generate_attachment_metadata($attachment_id, $upload['file']);
    wp_update_attachment_metadata($attachment_id, $attach_data);

    $gallery_ids[] = $attachment_id;
    $gallery_ids = array_filter($gallery_ids);
    update_post_meta($product_id, '_product_image_gallery', implode(',', $gallery_ids));
    error_log("✅ تم إضافة صورة المعرض $standardized_image_url للمنتج ID: $product_id");
}

/**
 * عملية المزامنة الكاملة: جلب الفئات -> جلب المنتجات لكل فئة -> مزامنة المنتجات.
 */
function aps_full_sync_process($delete_unused = false, $page_size = 100)
{
    $category_mapping = aps_fetch_categories(); // جلب الفئات (الرئيسية والفرعية)

    if (empty($category_mapping)) {
        echo '<div class="error">⚠️ فشل جلب الفئات.</div>';
        error_log('⚠️ فشل جلب الفئات.');
        return;
    }

    $all_imported_skus = [];
    $all_messages = [];

    // التكرار على جميع الفئات التي تم جلبها
    foreach ($category_mapping as $api_cat_id => $woo_term_id) {
        // جلب المنتجات لهذه الفئة الفرعية
        $products_url = "http://78.89.159.126:9393/TheOneAPIDarsh/api/Product/GetProductsByCategory?categoryId=$api_cat_id&pageNumber=1&pageSize=$page_size";
        $products = aps_fetch_api_data($products_url);

        if ($products === false) {
            error_log("⚠️ فشل جلب أو فك تشفير المنتجات للفئة ID: $api_cat_id");
            continue;
        }

        if (empty($products)) {
            error_log("⚠️ لا توجد منتجات في API للفئة ID: $api_cat_id");
            continue;
        }

        // معالجة المنتجات (تتضمن جلب التفاصيل وتحديد النوع)
        $result = aps_add_products_to_woocommerce($products, $category_mapping, false, $api_cat_id);
        $all_imported_skus = array_merge($all_imported_skus, $result['imported_skus']);
        $all_messages = array_merge($all_messages, $result['messages']);
    }

    // حذف المنتجات غير المستخدمة إذا طلب المستخدم ذلك
    if ($delete_unused) {
        aps_delete_products_not_in_api($all_imported_skus);
    }

    // عرض رسائل المزامنة
    foreach ($all_messages as $msg) {
        echo $msg;
    }
}

/**
 * عرض المنتجات وتشغيل المزامنة.
 */
function aps_display_products($category_id = 0, $api_url = '', $page_size = 100)
{
    $delete_unused = isset($_POST['delete_unused']) && $_POST['delete_unused'] == '1';
    aps_full_sync_process($delete_unused, $page_size);
}

/**
 * صفحة المزامنة اليدوية.
 */
function aps_export_page()
{
    $page_size = isset($_POST['page_size']) ? intval($_POST['page_size']) : 100;
?>
    <div class="wrap">
        <h2>مزامنة المنتجات</h2>
        <p>حالة المزامنة: <?php echo esc_html(aps_get_sync_status()); ?></p>
        <div class="aps-container">
            <form method="post" action="">
                <?php wp_nonce_field('aps_sync_action', 'aps_sync_nonce'); ?>

                <label for="page_size">عدد المنتجات لكل صفحة (لتقسيم العمل):</label><br>
                <input type="number" id="page_size" name="page_size" value="<?php echo esc_attr($page_size); ?>" min="1" max="500" required /><br><br>

                <input type="checkbox" id="clear_cache" name="clear_cache" value="1">
                <label for="clear_cache">مسح الكاش قبل المزامنة</label><br><br>

                <input type="checkbox" id="delete_unused" name="delete_unused" value="1" <?php echo (isset($_POST['delete_unused']) ? 'checked' : ''); ?>>
                <label for="delete_unused">حذف المنتجات غير الموجودة في API</label><br><br>

                <input type="submit" name="sync_manual" value="تشغيل المزامنة يدويًا (كاملة)" class="button-primary">
                <input type="submit" name="aps_start_sync" value="بدء المزامنة التلقائية (كاملة)" class="button-primary">
                <input type="submit" name="aps_stop_sync" value="إيقاف المزامنة" class="button-secondary">
            </form>
        </div>
        <?php
        if (isset($_POST['sync_manual']) && check_admin_referer('aps_sync_action', 'aps_sync_nonce')) {
            aps_display_products(0, '', $page_size); // استدعاء الدالة الجديدة التي تستدعي aps_full_sync_process
            echo '<div class="notice notice-success"><p>تم تشغيل المزامنة اليدوية الكاملة!</p></div>';
        } elseif (isset($_POST['aps_start_sync']) && check_admin_referer('aps_sync_action', 'aps_sync_nonce')) {
            aps_start_auto_sync('', 0, $page_size); // تم تعديل aps_start_auto_sync في الخطوة التالية
            echo '<div class="notice notice-success"><p>بدأت المزامنة التلقائية الكاملة!</p></div>';
        } elseif (isset($_POST['aps_stop_sync']) && check_admin_referer('aps_sync_action', 'aps_sync_nonce')) {
            aps_stop_auto_sync();
            echo '<div class="notice notice-success"><p>توقفت المزامنة!</p></div>';
        }
        ?>
    </div>

    <script>
        document.querySelector('form').addEventListener('submit', function(e) {
            if (document.getElementById('delete_unused').checked) {
                if (!confirm('هل أنت متأكد من حذف المنتجات غير الموجودة في API؟ هذا لا يمكن التراجع عنه!')) {
                    e.preventDefault();
                }
            }
        });
    </script>
<?php
}

add_action('admin_menu', function () {
    add_menu_page(
        'مزامنة المنتجات',
        'مزامنة المنتجات',
        'manage_options',
        'aps-export',
        'aps_export_page',
        'dashicons-products',
        30
    );
});

/**
 * صفحة الإعدادات.
 */
function aps_settings_page()
{
    $username = get_option('aps_username', 'YourUsernameHere');
    $password = get_option('aps_password', 'YourPasswordHere');
    $encryption_key = get_option('aps_encryption_key', 'YourEncryptionKeyHere');
    $iv = get_option('aps_iv', 'YourIVHere');

    if (isset($_POST['submit_settings'])) {
        update_option('aps_username', sanitize_text_field($_POST['username']));
        update_option('aps_password', sanitize_text_field($_POST['password']));
        update_option('aps_encryption_key', sanitize_text_field($_POST['encryption_key']));
        update_option('aps_iv', sanitize_text_field($_POST['iv']));
        echo '<div class="updated"><p>تم حفظ المفاتيح بنجاح.</p></div>';
    }
?>
    <div class="wrap">
        <h2>إعدادات مزامنة المنتجات</h2>
        <form method="post" action="">
            <table class="form-table">
                <tr>
                    <th scope="row">اسم المستخدم:</th>
                    <td><input type="text" name="username" value="<?php echo esc_attr($username); ?>" style="width: 400px;" /></td>
                </tr>
                <tr>
                    <th scope="row">كلمة المرور:</th>
                    <td><input type="text" name="password" value="<?php echo esc_attr($password); ?>" style="width: 400px;" /></td>
                </tr>
                <tr>
                    <th scope="row">مفتاح التشفير:</th>
                    <td><input type="text" name="encryption_key" value="<?php echo esc_attr($encryption_key); ?>" style="width: 400px;" /></td>
                </tr>
                <tr>
                    <th scope="row">IV:</th>
                    <td><input type="text" name="iv" value="<?php echo esc_attr($iv); ?>" style="width: 400px;" /></td>
                </tr>
            </table>
            <input type="submit" name="submit_settings" class="button-primary" value="حفظ المفاتيح">
        </form>
    </div>
<?php
}

add_action('admin_menu', function () {
    add_submenu_page(
        'aps-export',
        'إعدادات',
        'إعدادات',
        'manage_options',
        'aps-settings',
        'aps_settings_page'
    );
});

/**
 * ✅ فلتر يجعل الـ Product ID في REST API هو ProductID الخاص بالـ API
 * مع الاحتفاظ بـ WooCommerce Post ID داخل meta_data ➜ wc_post_id
 */
add_filter('woocommerce_rest_prepare_product_object', 'aps_override_rest_product_id', 10, 3);
function aps_override_rest_product_id($response, $object, $request)
{
    if (is_wp_error($response) || !($response instanceof WP_REST_Response)) {
        return $response;
    }

    $api_product_id = get_post_meta($object->get_id(), '_product_id', true);

    if (!empty($api_product_id)) {
        $data = $response->get_data();

        // نخلي id اللي بيطلع في JSON = ProductID بتاع الـ API
        $data['id'] = (int) $api_product_id;

        // نضيف الـ WooCommerce Post ID كـ meta إضافية
        if (!isset($data['meta_data']) || !is_array($data['meta_data'])) {
            $data['meta_data'] = [];
        }

        $data['meta_data'][] = [
            'key'   => 'wc_post_id',
            'value' => $object->get_id(),
        ];

        $response->set_data($data);
    }

    return $response;
}

/**
 * إضافة أنماط CSS.
 */
add_action('admin_head', function () {
?>
    <style type="text/css">
        .aps-container {
            max-width: 800px;
            margin: 20px 0;
            padding: 20px;
            background: #fff;
            border: 1px solid #ccd0d4;
            box-shadow: 0 1px 1px rgba(0, 0, 0, .04);
        }

        .aps-container h2 {
            margin-top: 0;
        }

        .aps-container input[type="text"],
        .aps-container select {
            width: 100%;
            max-width: 500px;
            padding: 8px;
            margin-bottom: 10px;
        }

        .aps-container input[type="submit"] {
            background: #0070cc;
            color: #fff;
            border: none;
            padding: 10px 20px;
            cursor: pointer;
        }

        .aps-container input[type="submit"]:hover {
            background: #005599;
        }

        .success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
            padding: 10px;
            margin-top: 20px;
            border-radius: 4px;
        }

        .error {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
            padding: 20px;
            margin-top: 20px;
            border-radius: 4px;
        }
    </style>
<?php
});
