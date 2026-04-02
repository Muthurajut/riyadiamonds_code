<?php
/**
 * XStore Child Theme - Jewellery Product Page Custom UI
 * ✅ Size/Karat from Woo attributes
 * ✅ Diamond table + diamond weight/rate from ADMIN meta
 * ✅ Live Gold rate support from WP options
 * ✅ Gold Cost = selected KT live rate × selected KT weight
 * ✅ Making cost = selected KT weight × making per gram
 * ✅ GST on subtotal
 * ✅ UI: Move Qty + Cart(icon) + Wishlist beside bottom Buy Now
 * ✅ SKU below title + remove variation price range on product page
 * ✅ Variation SKU + Variation short description update dynamically
 */

/* -----------------------------
 * 1) Enqueue child theme styles
 * ----------------------------- */
add_action('wp_enqueue_scripts', 'theme_enqueue_styles', 1001);
function theme_enqueue_styles() {
	if (function_exists('etheme_child_styles')) {
		etheme_child_styles();
	}
}

/* -----------------------------------------
 * 2) Change "Select options" button to Buy Now
 * ----------------------------------------- */
add_filter('woocommerce_product_add_to_cart_text', 'change_select_options_text');
add_filter('woocommerce_product_single_add_to_cart_text', 'change_select_options_text');
function change_select_options_text($text) {
	if ($text === 'Select options') return 'Buy Now';
	return $text;
}

/* ----------------------------------------------------
 * 3) Enqueue JS/CSS only on single product pages
 * ---------------------------------------------------- */
add_action('wp_enqueue_scripts', function () {
	if (!is_product()) return;

	wp_enqueue_script('wc-add-to-cart-variation');

	wp_enqueue_script(
		'jwl-price',
		get_stylesheet_directory_uri() . '/jwl-price.js',
		['jquery', 'wc-add-to-cart-variation'],
		'2.1',
		true
	);

	wp_enqueue_script(
		'jwl-ui',
		get_stylesheet_directory_uri() . '/jwl-ui.js',
		['jquery', 'wc-add-to-cart-variation', 'jwl-price'],
		'1.0',
		true
	);

	wp_enqueue_style(
		'jwl-gold-price',
		get_stylesheet_directory_uri() . '/jwl-gold-price.css',
		[],
		'1.6'
	);
}, 20);

/* =========================================================
 * CONFIG: Change these attribute slugs if your store differs
 * ========================================================= */
function jwl_attr_slugs() {
	return [
		'size'  => 'pa_size',
		'karat' => 'pa_karat',
	];
}

/* ----------------------------------------------------
 * Helper: Get attribute options for a product
 * ---------------------------------------------------- */
function jwl_get_attribute_options(WC_Product $product, $attr_slug) {
	if (!$product) return [];

	if ($product->is_type('variable')) {
		$variation_attrs = $product->get_variation_attributes();
		if (isset($variation_attrs[$attr_slug]) && is_array($variation_attrs[$attr_slug])) {
			return array_values(array_filter($variation_attrs[$attr_slug]));
		}
	}

	$attrs = $product->get_attributes();
	if (!isset($attrs[$attr_slug])) return [];

	$attr = $attrs[$attr_slug];

	if (method_exists($attr, 'is_taxonomy') && $attr->is_taxonomy()) {
		$terms = wc_get_product_terms($product->get_id(), $attr_slug, ['fields' => 'all']);
		$out = [];
		foreach ($terms as $t) $out[] = $t->name;
		return $out;
	}

	if (method_exists($attr, 'get_options')) {
		return $attr->get_options();
	}

	return [];
}

/* ----------------------------------------------------
 * Helper: Get initial base price
 * ---------------------------------------------------- */
function jwl_get_initial_base_price(WC_Product $product) {
	if (!$product) return 0;

	if ($product->is_type('variable')) {
		return 0;
	}

	$sale = (float) $product->get_sale_price();
	if ($sale > 0) return (float) wc_get_price_to_display($product, ['price' => $sale]);

	$price = (float) $product->get_price();
	return $price > 0 ? (float) wc_get_price_to_display($product, ['price' => $price]) : 0;
}

/* ----------------------------------------------------
 * Helper: Read admin meta
 * ---------------------------------------------------- */
function jwl_get_product_meta_values(WC_Product $product) {
	$pid = $product->get_id();

	$gold_weight_14k   = (float) get_post_meta($pid, '_jwl_gold_weight_14k', true);
	$gold_weight_18k   = (float) get_post_meta($pid, '_jwl_gold_weight_18k', true);
	$gold_weight_24k   = (float) get_post_meta($pid, '_jwl_gold_weight_24k', true);

	$diamond_weight_ct = (float) get_post_meta($pid, '_jwl_diamond_total_weight', true);
	$diamond_rate_ct   = (float) get_post_meta($pid, '_jwl_diamond_rate', true);

	$making_per_gram   = (float) get_post_meta($pid, '_jwl_making_per_gram', true);

	$gst_percent = (float) get_post_meta($pid, '_jwl_gst_percent', true);
	if ($gst_percent <= 0) $gst_percent = 3;

	$diamond_rows = get_post_meta($pid, '_jwl_diamond_rows', true);
	if (!is_array($diamond_rows)) $diamond_rows = [];

	$gold_rate_14k = (float) get_option('bud_gold_rate_14k', 0);
	$gold_rate_18k = (float) get_option('bud_gold_rate_18k', 0);
	$gold_rate_24k = (float) get_option('bud_gold_rate_24k', 0);
	$gold_updated  = (string) get_option('bud_gold_rate_updated_at', '');

	return [
		'gold_weight_14k'   => $gold_weight_14k,
		'gold_weight_18k'   => $gold_weight_18k,
		'gold_weight_24k'   => $gold_weight_24k,
		'gold_rate_14k'     => $gold_rate_14k,
		'gold_rate_18k'     => $gold_rate_18k,
		'gold_rate_24k'     => $gold_rate_24k,
		'gold_updated'      => $gold_updated,
		'diamond_weight_ct' => $diamond_weight_ct,
		'diamond_rate_ct'   => $diamond_rate_ct,
		'making_per_gram'   => $making_per_gram,
		'gst_percent'       => $gst_percent,
		'diamond_rows'      => $diamond_rows,
	];
}

/* ----------------------------------------------------
 * 4) Render UI blocks above Add to Cart
 * ---------------------------------------------------- */
add_action('woocommerce_before_add_to_cart_button', function () {
	global $product;
	if (!$product || !is_a($product, 'WC_Product')) return;

	$slugs = jwl_attr_slugs();
	$size_slug  = $slugs['size'];
	$karat_slug = $slugs['karat'];

	$size_options  = jwl_get_attribute_options($product, $size_slug);
	$karat_options = jwl_get_attribute_options($product, $karat_slug);

	$meta = jwl_get_product_meta_values($product);

	$gold_weight_14k    = $meta['gold_weight_14k'];
	$gold_weight_18k    = $meta['gold_weight_18k'];
	$gold_weight_24k    = $meta['gold_weight_24k'];

	$gold_rate_14k      = $meta['gold_rate_14k'];
	$gold_rate_18k      = $meta['gold_rate_18k'];
	$gold_rate_24k      = $meta['gold_rate_24k'];
	$gold_updated       = $meta['gold_updated'];

	$diamond_weight_ct  = $meta['diamond_weight_ct'];
	$diamond_rate_ct    = $meta['diamond_rate_ct'];
	$making_per_gram    = $meta['making_per_gram'];
	$gst_percent        = $meta['gst_percent'];
	$diamond_rows       = $meta['diamond_rows'];

	$total_qty = 0;
	foreach ($diamond_rows as $r) {
		$total_qty += isset($r['qty']) ? (int)$r['qty'] : 0;
	}

	$updated = $gold_updated ? date_i18n('d M Y, h:i A', strtotime($gold_updated)) : date('d M Y');
	?>
	<div id="jwl-config"
		data-gold-weight-14k="<?php echo esc_attr($gold_weight_14k); ?>"
		data-gold-weight-18k="<?php echo esc_attr($gold_weight_18k); ?>"
		data-gold-weight-24k="<?php echo esc_attr($gold_weight_24k); ?>"
		data-gold-rate-14k="<?php echo esc_attr($gold_rate_14k); ?>"
		data-gold-rate-18k="<?php echo esc_attr($gold_rate_18k); ?>"
		data-gold-rate-24k="<?php echo esc_attr($gold_rate_24k); ?>"
		data-diamond-weight="<?php echo esc_attr($diamond_weight_ct); ?>"
		data-diamond-rate="<?php echo esc_attr($diamond_rate_ct); ?>"
		data-making-per-gram="<?php echo esc_attr($making_per_gram); ?>"
		data-gst="<?php echo esc_attr($gst_percent); ?>"
		data-updated="<?php echo esc_attr($updated); ?>"
		data-attr-size="<?php echo esc_attr($size_slug); ?>"
		data-attr-karat="<?php echo esc_attr($karat_slug); ?>">
	</div>

	<div class="jwl-wrap">

		<?php if (!empty($karat_options)) : ?>
		<div class="jwl-acc">
			<div class="jwl-acc-h">
				<div class="jwl-acc-title">Gold Details</div>
				<button type="button" class="jwl-acc-toggle" aria-expanded="true">−</button>
			</div>
			<div class="jwl-acc-b jwl-open">
				<div class="jwl-toggle">
					<?php
					$first = true;
					foreach ($karat_options as $k) {
						echo '<label>
								<input type="radio" name="jwl_gold_kt" value="'.esc_attr($k).'" '.($first?'checked':'').'>
								<span>'.esc_html($k).'</span>
							</label>';
						$first = false;
					}
					?>
				</div>
				<div class="jwl-muted">Net-weight = <b id="jwl-net-weight-display">0 gms</b></div>
				<div class="jwl-muted">Gold Rate / gm = <b id="jwl-rate-per-gram-display">₹0</b></div>
				<div class="jwl-muted">Rate updated: <span id="jwl-rate-updated"><?php echo esc_html($updated); ?></span></div>
			</div>
		</div>
		<?php endif; ?>

		<?php if (!empty($diamond_rows)) : ?>
		<div class="jwl-acc">
			<div class="jwl-acc-h">
				<div class="jwl-acc-title">Diamond Details</div>
				<button type="button" class="jwl-acc-toggle" aria-expanded="false">+</button>
			</div>
			<div class="jwl-acc-b">
				<table class="jwl-table">
					<thead>
						<tr>
							<th>SHAPE</th><th>S.SIZE</th><th>MM</th><th>QTY</th><th>PTS</th><th>WEIGHT</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($diamond_rows as $r) : ?>
							<tr>
								<td><?php echo esc_html($r['shape'] ?? ''); ?></td>
								<td><?php echo esc_html($r['ssize'] ?? ''); ?></td>
								<td><?php echo esc_html($r['mm'] ?? ''); ?></td>
								<td><?php echo esc_html($r['qty'] ?? ''); ?></td>
								<td><?php echo esc_html($r['pts'] ?? ''); ?></td>
								<td><b><?php echo esc_html($r['weight'] ?? ''); ?></b></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ($diamond_weight_ct > 0) : ?>
					<div class="jwl-muted">Total weight = <b><?php echo esc_html($diamond_weight_ct); ?> cts</b></div>
				<?php endif; ?>

				<?php if ($diamond_rate_ct > 0) : ?>
					<div class="jwl-muted">Diamond Cost / ct = <b>₹<?php echo esc_html(number_format($diamond_rate_ct, 0)); ?></b></div>
				<?php endif; ?>

				<div class="jwl-muted">Number of Diamonds = <b><?php echo esc_html($total_qty); ?></b></div>
			</div>
		</div>
		<?php endif; ?>

		<?php if (!empty($size_options)) : ?>
		<div class="jwl-acc">
			<div class="jwl-acc-h">
				<div class="jwl-acc-title">Select Size</div>
				<button type="button" class="jwl-acc-toggle" aria-expanded="false">+</button>
			</div>
			<div class="jwl-acc-b">
				<div class="jwl-size-grid">
					<?php
					$first = true;
					foreach ($size_options as $s) {
						echo '<label class="jwl-size">
								<input type="radio" name="jwl_size" value="'.esc_attr($s).'" '.($first?'checked':'').'>
								<span>'.esc_html($s).'</span>
							</label>';
						$first = false;
					}
					?>
				</div>
			</div>
		</div>
		<?php endif; ?>

		<div class="jwl-acc">
			<div class="jwl-acc-h">
				<div class="jwl-acc-title">Price Breakup</div>
				<button type="button" class="jwl-acc-toggle" aria-expanded="true">−</button>
			</div>
			<div class="jwl-acc-b jwl-open">
				<div class="jwl-break">
					<div><span>Gold Cost</span><b id="jwl-gold">₹0</b></div>
					<div><span>Diamond Cost</span><b id="jwl-diamond">₹0</b></div>
					<div><span>Making Cost</span><b id="jwl-making">₹0</b></div>
					<div><span>GST</span><b id="jwl-gst">₹0</b></div>
					<div class="jwl-total"><span>Total</span><b id="jwl-total">₹0</b></div>
				</div>
			</div>
		</div>
	</div>

	<input type="hidden" name="jwl_total_price" id="jwl_total_price" value="">
	<input type="hidden" name="jwl_gold_kt_hidden" id="jwl_gold_kt_hidden" value="">
	<input type="hidden" name="jwl_size_hidden" id="jwl_size_hidden" value="">
	<?php
});

/* =========================================================
 * ADMIN: Meta Fields
 * ========================================================= */
add_action('woocommerce_product_options_general_product_data', function () {
	echo '<div class="options_group">';

	woocommerce_wp_text_input([
		'id' => '_jwl_gold_weight_14k',
		'label' => '14K Weight (gms)',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.001', 'min' => '0'],
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_gold_weight_18k',
		'label' => '18K Weight (gms)',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.001', 'min' => '0'],
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_gold_weight_24k',
		'label' => '24K Weight (gms) [Optional]',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.001', 'min' => '0'],
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_diamond_total_weight',
		'label' => 'Diamond Total Weight (cts) [Optional]',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.001', 'min' => '0'],
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_diamond_rate',
		'label' => 'Diamond Cost Per Ct (₹) [Optional]',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.01', 'min' => '0'],
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_making_per_gram',
		'label' => 'Making Cost Per Gram (₹)',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.01', 'min' => '0'],
		'description' => 'Example: 1200',
		'desc_tip' => true,
	]);

	woocommerce_wp_text_input([
		'id' => '_jwl_gst_percent',
		'label' => 'GST (%)',
		'type' => 'number',
		'custom_attributes' => ['step' => '0.01', 'min' => '0'],
		'description' => 'Default 3 if empty.',
		'desc_tip' => true,
	]);

	echo '</div>';
});

/* Diamond rows admin UI */
add_action('woocommerce_product_options_general_product_data', function () {
	global $post;

	$rows = get_post_meta($post->ID, '_jwl_diamond_rows', true);
	if (!is_array($rows)) $rows = [];

	echo '<div class="options_group">';
	echo '<p class="form-field"><strong>Diamond Details Table</strong></p>';

	echo '<table style="width:100%; border-collapse:collapse;" id="jwl-diamond-admin-table">';
	echo '<thead>
			<tr>
				<th style="text-align:left;">Shape</th>
				<th style="text-align:left;">S.Size</th>
				<th style="text-align:left;">MM</th>
				<th style="text-align:left;">Qty</th>
				<th style="text-align:left;">Pts</th>
				<th style="text-align:left;">Weight</th>
				<th></th>
			</tr>
		</thead><tbody>';

	$i = 0;
	foreach ($rows as $r) {
		$shape  = $r['shape']  ?? '';
		$ssize  = $r['ssize']  ?? '';
		$mm     = $r['mm']     ?? '';
		$qty    = $r['qty']    ?? '';
		$pts    = $r['pts']    ?? '';
		$weight = $r['weight'] ?? '';

		echo '<tr>
			<td><input type="text" name="jwl_diamond_rows['.$i.'][shape]" value="'.esc_attr($shape).'" style="width:100%"></td>
			<td><input type="text" name="jwl_diamond_rows['.$i.'][ssize]" value="'.esc_attr($ssize).'" style="width:100%"></td>
			<td><input type="text" name="jwl_diamond_rows['.$i.'][mm]" value="'.esc_attr($mm).'" style="width:100%"></td>
			<td><input type="number" step="1" min="0" name="jwl_diamond_rows['.$i.'][qty]" value="'.esc_attr($qty).'" style="width:100%"></td>
			<td><input type="number" step="0.001" min="0" name="jwl_diamond_rows['.$i.'][pts]" value="'.esc_attr($pts).'" style="width:100%"></td>
			<td><input type="number" step="0.001" min="0" name="jwl_diamond_rows['.$i.'][weight]" value="'.esc_attr($weight).'" style="width:100%"></td>
			<td><button type="button" class="button jwl-remove-row">Remove</button></td>
		</tr>';
		$i++;
	}

	echo '</tbody></table>';
	echo '<p><button type="button" class="button button-primary" id="jwl-add-row">Add Row</button></p>';
	echo '</div>';
	?>
	<script>
		(function(){
			const table = document.getElementById('jwl-diamond-admin-table');
			if(!table) return;

			const addBtn = document.getElementById('jwl-add-row');
			const tbody = table.querySelector('tbody');

			function getNextIndex(){ return tbody.querySelectorAll('tr').length; }

			addBtn.addEventListener('click', function(){
				const i = getNextIndex();
				const tr = document.createElement('tr');
				tr.innerHTML = `
					<td><input type="text" name="jwl_diamond_rows[${i}][shape]" style="width:100%"></td>
					<td><input type="text" name="jwl_diamond_rows[${i}][ssize]" style="width:100%"></td>
					<td><input type="text" name="jwl_diamond_rows[${i}][mm]" style="width:100%"></td>
					<td><input type="number" step="1" min="0" name="jwl_diamond_rows[${i}][qty]" style="width:100%"></td>
					<td><input type="number" step="0.001" min="0" name="jwl_diamond_rows[${i}][pts]" style="width:100%"></td>
					<td><input type="number" step="0.001" min="0" name="jwl_diamond_rows[${i}][weight]" style="width:100%"></td>
					<td><button type="button" class="button jwl-remove-row">Remove</button></td>
				`;
				tbody.appendChild(tr);
			});

			tbody.addEventListener('click', function(e){
				if(e.target && e.target.classList.contains('jwl-remove-row')){
					e.preventDefault();
					e.target.closest('tr').remove();
				}
			});
		})();
	</script>
	<?php
});

/* Save meta fields */
add_action('woocommerce_admin_process_product_object', function ($product) {
	$pid = $product->get_id();

	$fields = [
		'_jwl_gold_weight_14k',
		'_jwl_gold_weight_18k',
		'_jwl_gold_weight_24k',
		'_jwl_diamond_total_weight',
		'_jwl_diamond_rate',
		'_jwl_making_per_gram',
		'_jwl_gst_percent'
	];

	foreach ($fields as $f) {
		if (isset($_POST[$f])) {
			update_post_meta($pid, $f, wc_clean($_POST[$f]));
		}
	}

	if (isset($_POST['jwl_diamond_rows']) && is_array($_POST['jwl_diamond_rows'])) {
		$clean = [];
		foreach ($_POST['jwl_diamond_rows'] as $r) {
			if (!is_array($r)) continue;

			$shape  = isset($r['shape']) ? wc_clean($r['shape']) : '';
			$ssize  = isset($r['ssize']) ? wc_clean($r['ssize']) : '';
			$mm     = isset($r['mm']) ? wc_clean($r['mm']) : '';
			$qty    = isset($r['qty']) ? (int) $r['qty'] : 0;
			$pts    = isset($r['pts']) ? (float) $r['pts'] : 0;
			$weight = isset($r['weight']) ? (float) $r['weight'] : 0;

			if ($shape==='' && $ssize==='' && $mm==='' && $qty===0 && $pts==0 && $weight==0) continue;

			$clean[] = [
				'shape' => $shape,
				'ssize' => $ssize,
				'mm' => $mm,
				'qty' => $qty,
				'pts' => $pts,
				'weight' => $weight,
			];
		}
		update_post_meta($pid, '_jwl_diamond_rows', $clean);
	} else {
		delete_post_meta($pid, '_jwl_diamond_rows');
	}
});

/* Remove variable price range on single product page */
add_filter('woocommerce_variable_price_html', function($price, $product){
	if (is_product()) {
		return '';
	}
	return $price;
}, 10, 2);



/* Hide SKU in bottom meta (keep categories etc.) */
add_action('wp_enqueue_scripts', function () {
	if (!is_product()) return;

	$css = '
		.product_meta .sku_wrapper{display:none !important;}
		.jwl-sku-below-title{
			margin:6px 0 8px;
			font-size:13px;
			color:#666;
		}
		.jwl-sku-below-title span{font-weight:600;color:#111;}
		.jwl-shortdesc-below-title{
			margin:0 0 14px;
			font-size:14px;
			color:#444;
			line-height:1.6;
		}
		.jwl-shortdesc-below-title p{
			margin:0 0 8px;
		}
	';
	wp_add_inline_style('jwl-gold-price', $css);
}, 60);



/* ---------------------------------------------------
   Move short description under product title
---------------------------------------------------- */

/* Remove default short description position */
remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20);

/* Add custom block under title */
add_action('woocommerce_single_product_summary', 'jwl_product_meta_under_title', 6);

function jwl_product_meta_under_title(){

    global $product;

    if(!$product) return;

    $sku = $product->get_sku();
    $short_desc = $product->get_short_description();

    echo '<div class="jwl-meta-under-title">';

        if($sku){
            echo '<div class="jwl-product-sku">';
            echo '<strong>PRODUCT CODE:</strong> ';
            echo '<span id="jwl-dynamic-sku">'.esc_html($sku).'</span>';
            echo '</div>';
        }

        if($short_desc){
            echo '<div class="jwl-product-shortdesc">';
            echo wpautop($short_desc);
            echo '</div>';
        }

    echo '</div>';
}


/* ---------------------------------------------------
   Update SKU dynamically when variation changes
---------------------------------------------------- */

add_filter('woocommerce_available_variation', function($data, $product, $variation){

    $data['variation_sku'] = $variation->get_sku();

    return $data;

},10,3);

//google tag manager codes updation

function add_gtm_head_script() {
?>
<!-- Google Tag Manager -->
<script>
(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','GTM-534786T7');
</script>
<!-- End Google Tag Manager -->
<?php
}
add_action('wp_head', 'add_gtm_head_script');

function add_gtm_body_script() {
?>
<!-- Google Tag Manager (noscript) -->
<noscript>
<iframe src="https://www.googletagmanager.com/ns.html?id=GTM-534786T7"
height="0" width="0" style="display:none;visibility:hidden"></iframe>
</noscript>
<!-- End Google Tag Manager -->
<?php
}
add_action('wp_body_open', 'add_gtm_body_script');



add_filter('woocommerce_add_cart_item_data', function ($cart_item_data, $product_id) {

    if (isset($_POST['jwl_total_price'])) {
        $cart_item_data['jwl_custom_price'] = floatval($_POST['jwl_total_price']);
    }

    return $cart_item_data;

}, 10, 2);


add_action('woocommerce_before_calculate_totals', function ($cart) {

    if (is_admin() && !defined('DOING_AJAX')) return;

    foreach ($cart->get_cart() as $cart_item) {

        if (isset($cart_item['jwl_custom_price'])) {
            $cart_item['data']->set_price($cart_item['jwl_custom_price']);
        }
    }

}, 20);