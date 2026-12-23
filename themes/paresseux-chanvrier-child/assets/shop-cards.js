(function ($) {
    'use strict';

    document.addEventListener('click', function (event) {
        var modal = document.getElementById('pcc-modal');
        if (modal && (event.target === modal || event.target.closest('[data-close]'))) {
            modal.close();
            return;
        }

        var toggle = event.target.closest('.pcc-toggle');
        if (toggle) {
            var panel = document.getElementById(toggle.getAttribute('aria-controls'));
            var open = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (panel) {
                panel.classList.toggle('is-open', open);
            }
            return;
        }

        var filter = event.target.closest('.pcc-filter');
        if (filter) {
            applyFilter(filter);
            return;
        }

        var option = event.target.closest('.pcc-option');
        if (option && !option.disabled) {
            selectOption(option);
            return;
        }

        var step = event.target.closest('.pcc-qty__btn');
        if (step && !step.disabled) {
            var input = step.closest('.pcc-qty').querySelector('.pcc-qty__input');
            input.value = (parseInt(input.value, 10) || 1) + parseInt(step.dataset.step, 10);
            clampQuantity(input);
            updateTotal(input.closest('.product'));
            return;
        }

        var add = event.target.closest('.pcc-add');
        if (add && !add.disabled) {
            addToCart(add);
        }
    });

    document.addEventListener('input', function (event) {
        if (event.target.matches('.pcc-qty__input')) {
            updateTotal(event.target.closest('.product'));
        }
    });

    document.addEventListener('change', function (event) {
        if (event.target.matches('.pcc-qty__input')) {
            clampQuantity(event.target);
            updateTotal(event.target.closest('.product'));
        }
    });

    /* Mobile : boutons "Trier" et "Filtrer" qui affichent ou masquent le tri
   et les filtres. L'affichage est géré par le CSS (media query mobile). */
    function initMobileToggles() {
        var panels = [
            { el: document.querySelector('form.woocommerce-ordering'), label: 'Trier', id: 'pcc-panel-sort' },
            { el: document.querySelector('.pcc-filters'), label: 'Filtrer', id: 'pcc-panel-filters' },
        ].filter(function (panel) {
            return panel.el;
        });

        if (!panels.length) {
            return;
        }

        var bar = document.createElement('div');
        bar.className = 'pcc-toolbar';

        panels.forEach(function (panel) {
            panel.el.id = panel.el.id || panel.id;
            panel.el.classList.add('pcc-collapsible');

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'pcc-toggle';
            button.textContent = panel.label;
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-controls', panel.el.id);
            bar.appendChild(button);
        });

        panels[0].el.parentNode.insertBefore(bar, panels[0].el);
    }

    function selectOption(option) {
        var card = option.closest('.product');
        var changed = !option.classList.contains('is-active');

        card.querySelectorAll('.pcc-option').forEach(function (other) {
            var active = other === option;
            other.classList.toggle('is-active', active);
            other.setAttribute('aria-checked', active ? 'true' : 'false');
        });

        var price = card.querySelector('.pcc-price');
        if (price) {
            price.innerHTML = option.dataset.price;
        }

        var quantity = card.querySelector('.pcc-qty__input');
        if (option.dataset.max) {
            quantity.max = option.dataset.max;
        } else {
            quantity.removeAttribute('max');
        }
        if (changed) {
            quantity.value = 1;
        }
        clampQuantity(quantity);

        card.querySelectorAll('.pcc-qty__btn, .pcc-qty__input').forEach(function (control) {
            control.disabled = false;
        });

        var add = card.querySelector('.pcc-add');
        add.disabled = false;
        add.dataset.variationId = option.dataset.variationId;

        updateTotal(card);
        setMessage(card, '');
    }

    function applyFilter(button) {
        var slug = button.dataset.filter;

        button.closest('.pcc-filters').querySelectorAll('.pcc-filter').forEach(function (other) {
            var active = other === button;
            other.classList.toggle('is-active', active);
            other.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        document.querySelectorAll('li.product').forEach(function (card) {
            card.hidden = 'all' !== slug && !card.classList.contains('product_cat-' + slug);
        });
    }

    function clampQuantity(input) {
        var max = parseInt(input.max, 10);
        var value = parseInt(input.value, 10);

        if (isNaN(value) || value < 1) {
            value = 1;
        }
        if (!isNaN(max) && value > max) {
            value = max;
        }
        input.value = value;
    }

    function formatPrice(amount) {
        return new Intl.NumberFormat(pccShop.locale, {
            style: 'currency',
            currency: pccShop.currency,
        }).format(amount);
    }

    function updateTotal(card) {
        var active = card.querySelector('.pcc-option.is-active');
        var total = card.querySelector('.pcc-total');
        if (!active || !total) {
            return;
        }

        var quantity = parseInt(card.querySelector('.pcc-qty__input').value, 10) || 1;
        total.querySelector('.pcc-total__amount').textContent = formatPrice(parseFloat(active.dataset.amount) * quantity);
        total.hidden = false;
    }

    function openModal(summary) {
        var modal = document.getElementById('pcc-modal');
        if (!modal) {
            return;
        }
        modal.querySelector('.pcc-modal__summary').textContent = summary;
        modal.showModal();
    }

    function addToCart(button) {
        var card = button.closest('.product');
        var quantity = card.querySelector('.pcc-qty__input');
        clampQuantity(quantity);

        var body = new URLSearchParams({
            product_id: button.dataset.variationId,
            quantity: quantity.value,
        });

        button.disabled = true;
        button.classList.add('is-loading');

        fetch(pccShop.ajaxUrl, { method: 'POST', body: body })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (data.error) {
                    throw new Error('add_to_cart');
                }

                // Sans le bouton en 3e argument, WooCommerce n'ajoute pas "Voir le panier" dans la card.
                $(document.body).trigger('added_to_cart', [data.fragments, data.cart_hash]);

                var title = card.querySelector('.woocommerce-loop-product__title');
                var active = card.querySelector('.pcc-option.is-active');
                openModal(
                    (title ? title.textContent.trim() + ' · ' : '') +
                    active.textContent.trim() + ' × ' + quantity.value + ' = ' +
                    card.querySelector('.pcc-total__amount').textContent
                );

                quantity.value = 1;
                updateTotal(card);
                setMessage(card, '');
            })
            .catch(function () {
                setMessage(card, pccShop.error);
            })
            .finally(function () {
                button.disabled = false;
                button.classList.remove('is-loading');
            });
    }

    function setMessage(card, text) {
        var message = card.querySelector('.pcc-message');
        if (message) {
            message.textContent = text;
        }
    }
    initMobileToggles();
})(jQuery);