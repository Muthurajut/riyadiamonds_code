(function ($) {

  function money(n) {
    n = Number(n || 0);
    return "₹" + Math.round(n).toLocaleString("en-IN");
  }

  function ensurePriceEl() {
    let $priceWrap = $('.summary .price').first();

    if (!$priceWrap.length) {
      const $title = $('.summary .product_title').first();
      if ($title.length) {
        $title.after('<p class="price"><span class="amount">₹0</span></p>');
        $priceWrap = $('.summary .price').first();
      }
    }

    return $priceWrap;
  }

  function setWooPrice(total) {
    const formatted = `<span class="woocommerce-Price-amount amount"><bdi>${money(total)}</bdi></span>`;
    const $priceWrap = ensurePriceEl();

    if ($priceWrap.length) $priceWrap.html(formatted);
    $('.woocommerce-variation-price .price').html(formatted);
  }

  // ✅ optimized (no interval loop)
  function forcePriceOverride(total) {
    setWooPrice(total);
    setTimeout(() => setWooPrice(total), 120);
    setTimeout(() => setWooPrice(total), 300);
  }

  function getAttrSelect(names) {
    for (let name of names) {
      const $sel = $(`.variations select[name="${name}"]`);
      if ($sel.length) return $sel;
    }
    return $();
  }

  function setSelectByClosestMatch($select, desired) {
    if (!$select.length || !desired) return false;

    desired = String(desired).trim().toLowerCase();
    let matchedVal = null;

    $select.find("option").each(function () {
      const val = ($(this).val() || "").toLowerCase();
      const txt = ($(this).text() || "").toLowerCase();

      if (val === desired || txt === desired) {
        matchedVal = $(this).val();
        return false;
      }
    });

    if (!matchedVal) {
      $select.find("option").each(function () {
        const val = ($(this).val() || "").toLowerCase();
        const txt = ($(this).text() || "").toLowerCase();
        if (txt.includes(desired) || val.includes(desired)) {
          matchedVal = $(this).val();
          return false;
        }
      });
    }

    if (matchedVal) {
      $select.val(matchedVal).trigger("change");
      return true;
    }

    return false;
  }

  function hideWooRowsForSizeAndKarat() {
    const selectors = [
      'attribute_pa_size', 'attribute_size', 'attribute_pa_ring-size', 'attribute_pa_ringsize',
      'attribute_pa_karat', 'attribute_karat', 'attribute_pa_kt', 'attribute_kt', 'attribute_pa_gold_kt'
    ];

    selectors.forEach(name => {
      const $select = $(`.variations select[name="${name}"]`);
      if ($select.length) $select.closest("tr").addClass("jwl-hide-woo-row");
    });
  }

  function syncCustomToWoo() {
    const $size = getAttrSelect([
      "attribute_pa_size", "attribute_size", "attribute_pa_ring-size", "attribute_pa_ringsize"
    ]);

    const $kt = getAttrSelect([
      "attribute_pa_karat", "attribute_karat", "attribute_pa_kt", "attribute_kt", "attribute_pa_gold_kt"
    ]);

    const size = $('input[name="jwl_size"]:checked').val() || "";
    const kt = $('input[name="jwl_gold_kt"]:checked').val() || "";

    if ($size.length) setSelectByClosestMatch($size, size);

    if ($kt.length) {
      [kt, `${kt}k`, `${kt}kt`, `${kt} kt`].some(v => setSelectByClosestMatch($kt, v));
    }
  }

  function activateFirstVisibleVariation() {
    const $form = $('form.variations_form').first();
    if (!$form.length) return;

    $form.find('.variations select').each(function () {
      const $select = $(this);
      const name = $select.attr('name') || '';

      if (name.includes('size') || name.includes('karat') || name.includes('kt')) return;

      if (!$select.val()) {
        const $first = $select.find('option[value!=""]').first();
        if ($first.length) $select.val($first.val()).trigger('change');
      }
    });

    setTimeout(() => {
      $form.trigger('check_variations');
      $form.trigger('woocommerce_variation_select_change');
    }, 100);
  }

  function getConfig() {
    const cfg = $("#jwl-config");

    return {
      goldWeight14k: +cfg.data("gold-weight-14k") || 0,
      goldWeight18k: +cfg.data("gold-weight-18k") || 0,
      goldWeight24k: +cfg.data("gold-weight-24k") || 0,
      goldRate14k: +cfg.data("gold-rate-14k") || 0,
      goldRate18k: +cfg.data("gold-rate-18k") || 0,
      goldRate24k: +cfg.data("gold-rate-24k") || 0,
      diamondWeight: +cfg.data("diamond-weight") || 0,
      diamondRate: +cfg.data("diamond-rate") || 0,
      makingPerGram: +cfg.data("making-per-gram") || 0,
      gstPercent: +cfg.data("gst") || 0
    };
  }

  function getSelectedValues() {
    const cfg = getConfig();
    const kt = ($('input[name="jwl_gold_kt"]:checked').val() || "").toLowerCase();

    if (kt.includes("14")) return { goldWeight: cfg.goldWeight14k, goldRate: cfg.goldRate14k };
    if (kt.includes("18")) return { goldWeight: cfg.goldWeight18k, goldRate: cfg.goldRate18k };
    if (kt.includes("24")) return { goldWeight: cfg.goldWeight24k, goldRate: cfg.goldRate24k };

    return { goldWeight: cfg.goldWeight18k, goldRate: cfg.goldRate18k };
  }

  function updateVariationMeta(variation) {
    const $sku = $('#jwl-dynamic-sku');
    if (!$sku.length) return;

    const sku = variation?.jwl_variation_sku || $sku.data('base-sku') || $sku.text();
    $sku.text(sku);
  }

  function getQty() {
    const qty = parseInt($('form.cart input.qty').val());
    return isNaN(qty) || qty < 1 ? 1 : qty;
  }

  function calc() {
    const cfgEl = $("#jwl-config");
    if (!cfgEl.length) return;

    const cfg = getConfig();
    const selected = getSelectedValues();

    const goldCost = selected.goldWeight * selected.goldRate;
    const diamondCost = cfg.diamondWeight * cfg.diamondRate;
    const makingCost = selected.goldWeight * cfg.makingPerGram;

    $("#jwl-net-weight-display").text(selected.goldWeight + " gms");
    $("#jwl-rate-per-gram-display").text(money(selected.goldRate));

    const subTotal = goldCost + diamondCost + makingCost;
    const gst = subTotal * (cfg.gstPercent / 100);
    const total = (subTotal + gst) * getQty();

    $("#jwl-gold").text(money(goldCost));
    $("#jwl-diamond").text(money(diamondCost));
    $("#jwl-making").text(money(makingCost));
    $("#jwl-gst").text(money(gst));
    $("#jwl-total").text(money(total));

    $("#jwl_total_price").val(Math.round(total));
    $("#jwl_gold_kt_hidden").val($('input[name="jwl_gold_kt"]:checked').val() || "");
    $("#jwl_size_hidden").val($('input[name="jwl_size"]:checked').val() || "");

    forcePriceOverride(total);
  }

  // ✅ FINAL FIXED QTY EVENTS
  function bindQtyEvents() {
    const $qty = $('form.cart input.qty');
    if (!$qty.length) return;

    let debounce;

    // typing
    $qty.on('input change', function () {
      clearTimeout(debounce);
      debounce = setTimeout(calc, 300);
    });

    // plus / minus buttons
    $(document).on('click', '.plus, .minus, [data-quantity]', function () {
      setTimeout(calc, 250);
    });

    // ✅ mutation observer (fixes XStore issue)
    const qtyInput = $qty.get(0);
    if (qtyInput) {
      let lastVal = qtyInput.value;

      const observer = new MutationObserver(() => {
        if (qtyInput.value !== lastVal) {
          lastVal = qtyInput.value;
          calc();
        }
      });

      observer.observe(qtyInput, {
        attributes: true,
        attributeFilter: ['value']
      });
    }
  }

  // EVENTS
  $(document).on("change", 'input[name="jwl_gold_kt"], input[name="jwl_size"]', function () {
    syncCustomToWoo();
    setTimeout(calc, 100);
  });

  $(document).on("found_variation", "form.variations_form", function (e, variation) {
    updateVariationMeta(variation);
    setTimeout(calc, 100);
  });

  $(document).on("reset_data", "form.variations_form", function () {
    updateVariationMeta(null);
    setTimeout(calc, 100);
  });

  $(window).on("load", function () {
    hideWooRowsForSizeAndKarat();
    syncCustomToWoo();
    ensurePriceEl();

    setTimeout(function () {
      activateFirstVisibleVariation();
      calc();
      bindQtyEvents();
    }, 300);
  });

})(jQuery);