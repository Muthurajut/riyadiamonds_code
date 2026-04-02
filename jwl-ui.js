(function ($) {

  /* =========================================================
   * ACCORDION TOGGLE
   * ========================================================= */
  function initAccordions() {
    $(document).on('click', '.jwl-acc-toggle', function () {
      const $btn  = $(this);
      const $body = $btn.closest('.jwl-acc').find('.jwl-acc-b').first();

      $body.toggleClass('jwl-open');

      const isOpen = $body.hasClass('jwl-open');
      $btn.text(isOpen ? '−' : '+');
      $btn.attr('aria-expanded', isOpen ? 'true' : 'false');
    });
  }

  /* =========================================================
   * MOVE BUY-NOW / QTY / CART ICON / WISHLIST INTO BOTTOM BAR
   * ========================================================= */
  function findBuyNowButton($form) {
    let $btn = $form.find('button.et-single-buy-now, a.et-single-buy-now').first();
    if ($btn.length) return $btn;
    $btn = $('.single_add_to_cart_button.et-single-buy-now').first();
    return $btn;
  }

  function findWishlist() {
    const sel = [
      '.et-wishlist-holder',
      '.et-wishlist',
      '.et-wishlist-btn',
      '.tinvwl_add_to_wishlist_button',
      '.tinv-wraper.tinv-wishlist',
      '.yith-wcwl-add-to-wishlist',
      '.yith-wcwl-add-button',
      '.yith-wcwl-wishlistaddedbrowse',
      '.yith-wcwl-wishlistexistsbrowse'
    ];
    for (const s of sel) {
      const $el = $(s).first();
      if ($el.length) return $el;
    }
    return $();
  }

  function ensureBar() {
    const $wrap = $('.jwl-wrap').first();
    if (!$wrap.length) return $();
    let $bar = $wrap.find('.jwl-bottom-actions').first();
    if ($bar.length) return $bar;
    $bar = $(`
      <div class="jwl-bottom-actions">
        <div class="jwl-buy-now-slot"></div>
        <div class="jwl-icons-slot"></div>
      </div>
    `);
    $wrap.append($bar);
    return $bar;
  }

  function moveControls() {
    const $form = $('form.cart').first();
    if (!$form.length) return false;
    const $buyNow = findBuyNowButton($form);
    if (!$buyNow.length) return false;

    const $cartBtn = $form
      .find('button.single_add_to_cart_button, a.single_add_to_cart_button')
      .filter(function () {
        return !$(this).is($buyNow);
      })
      .first();

    const $qty      = $form.find('.quantity').first();
    const $wishlist = findWishlist();
    const $bar      = ensureBar();
    if (!$bar.length) return false;

    const $buySlot  = $bar.find('.jwl-buy-now-slot');
    const $iconSlot = $bar.find('.jwl-icons-slot');

    if ($buyNow.length && !$buyNow.hasClass('jwl-moved-buy-now')) {
      $buyNow.addClass('jwl-moved-buy-now').appendTo($buySlot);
    }

    if ($qty.length && !$qty.hasClass('jwl-moved-qty')) {
      $qty.addClass('jwl-moved-qty').appendTo($iconSlot);
    }

    if ($cartBtn.length && !$cartBtn.hasClass('jwl-icon-cart-btn')) {
      $cartBtn.addClass('jwl-icon-cart-btn');
      $cartBtn.attr('aria-label', 'Add to cart');
      if (!$cartBtn.find('.jwl-sr').length) {
        $cartBtn.append('<span class="jwl-sr">Add to cart</span>');
      }
      $cartBtn.appendTo($iconSlot);
    }

    if ($wishlist.length && !$wishlist.hasClass('jwl-icon-wishlist')) {
      $wishlist.addClass('jwl-icon-wishlist').appendTo($iconSlot);
    }

    $form.addClass('jwl-cart-moved');
    return true;
  }

  function runWithRetries() {
    let tries = 0;
    const timer = setInterval(function () {
      tries++;
      const ok = moveControls();
      if (ok || tries >= 30) clearInterval(timer);
    }, 250);
  }

  /* =========================================================
   * INIT
   * ========================================================= */
  $(document).ready(function () {
    initAccordions();
  });

  $(window).on('load', function () {
    runWithRetries();
  });

  $(document).on('found_variation reset_data woocommerce_variation_has_changed', function () {
    runWithRetries();
  });

})(jQuery);