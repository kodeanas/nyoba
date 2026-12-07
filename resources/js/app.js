import { alertDialog, confirmDialog, promptDialog, showCopyDialog } from './dialog';

/**
 * Carousel sederhana berbasis scroll-snap.
 * Markup: [data-carousel] > [data-carousel-track] (slide = anak langsung),
 * opsional [data-carousel-prev], [data-carousel-next], [data-carousel-dot].
 * Tambahkan data-carousel-autoplay="false" untuk mematikan autoplay.
 */
const AUTOPLAY_DELAY = 5000;

document.querySelectorAll('[data-carousel]').forEach((carousel) => {
    const track = carousel.querySelector('[data-carousel-track]');
    const slides = Array.from(track.children);
    const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
    const isAutoplayEnabled = carousel.dataset.carouselAutoplay !== 'false';
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    let activeIndex = 0;
    let autoplayTimer = null;

    const goToSlide = (index) => {
        activeIndex = (index + slides.length) % slides.length;
        track.scrollTo({ left: slides[activeIndex].offsetLeft - slides[0].offsetLeft, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
    };

    const markActive = (index) => {
        activeIndex = index;
        dots.forEach((dot, dotIndex) => dot.setAttribute('aria-current', String(dotIndex === index)));
    };

    const stopAutoplay = () => clearInterval(autoplayTimer);
    const startAutoplay = () => {
        if (!isAutoplayEnabled || prefersReducedMotion) {
            return;
        }
        stopAutoplay();
        autoplayTimer = setInterval(() => goToSlide(activeIndex + 1), AUTOPLAY_DELAY);
    };

    carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => goToSlide(activeIndex - 1));
    carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => goToSlide(activeIndex + 1));
    dots.forEach((dot, index) => dot.addEventListener('click', () => goToSlide(index)));

    // Sinkronkan dot saat slide digeser manual (swipe / scroll).
    const observer = new IntersectionObserver(
        (entries) => entries.forEach((entry) => entry.isIntersecting && markActive(slides.indexOf(entry.target))),
        { root: track, threshold: 0.6 },
    );
    slides.forEach((slide) => observer.observe(slide));

    carousel.addEventListener('mouseenter', stopAutoplay);
    carousel.addEventListener('mouseleave', startAutoplay);
    carousel.addEventListener('focusin', stopAutoplay);
    carousel.addEventListener('focusout', startAutoplay);
    startAutoplay();
});

/**
 * Navbar HP/tablet: [data-nav] > [data-nav-toggle] membuka/menutup [data-nav-menu].
 * Tertutup otomatis saat klik di luar, tekan Escape, atau layar dilebarkan ke desktop.
 */
document.querySelectorAll('[data-nav]').forEach((nav) => {
    const toggle = nav.querySelector('[data-nav-toggle]');
    const menu = nav.querySelector('[data-nav-menu]');
    const desktopQuery = window.matchMedia('(min-width: 64rem)');

    const setOpen = (isOpen) => {
        menu.hidden = !isOpen;
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Tutup menu' : 'Buka menu');
    };

    toggle.addEventListener('click', () => setOpen(menu.hidden));
    menu.addEventListener('click', (event) => event.target.closest('a') && setOpen(false));

    document.addEventListener('click', (event) => {
        if (!menu.hidden && !nav.contains(event.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            setOpen(false);
            toggle.focus();
        }
    });

    desktopQuery.addEventListener('change', (event) => event.matches && setOpen(false));
});

/**
 * Form nickname store: preview kepala skin Minecraft mengikuti nickname yang diketik.
 */
document.querySelectorAll('[data-nickname-input]').forEach((input) => {
    const preview = input.form?.querySelector('[data-nickname-preview]');
    if (!preview) {
        return;
    }

    let debounceTimer = null;
    input.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            const nickname = input.value.trim();
            const skinName = nickname.length >= 3 ? encodeURIComponent(nickname) : 'MHF_Question';
            preview.src = `https://mc-heads.net/avatar/${skinName}/64`;
        }, 400);
    });
});

/**
 * Sidebar panel admin di HP/tablet: [data-admin-sidebar-open] membuka laci, overlay / tombol X / Escape menutup.
 */
const adminSidebar = document.querySelector('[data-admin-sidebar]');
if (adminSidebar) {
    const openButton = document.querySelector('[data-admin-sidebar-open]');
    const overlay = document.querySelector('[data-admin-sidebar-overlay]');

    const setSidebarOpen = (isOpen) => {
        adminSidebar.dataset.open = String(isOpen);
        overlay.hidden = !isOpen;
        openButton?.setAttribute('aria-expanded', String(isOpen));
        document.body.classList.toggle('overflow-hidden', isOpen);
    };

    openButton?.addEventListener('click', () => setSidebarOpen(true));
    overlay?.addEventListener('click', () => setSidebarOpen(false));
    adminSidebar.querySelector('[data-admin-sidebar-close]')?.addEventListener('click', () => setSidebarOpen(false));
    document.addEventListener('keydown', (event) => event.key === 'Escape' && setSidebarOpen(false));
    window.matchMedia('(min-width: 64rem)').addEventListener('change', (event) => event.matches && setSidebarOpen(false));
}

/**
 * Form admin: [data-auto-submit] mengirim form saat nilainya berubah (mis. pemilih server),
 * [data-confirm="pesan"] meminta konfirmasi lewat pop up sendiri (resources/js/dialog.js) sebelum form dikirim.
 */
document.querySelectorAll('[data-auto-submit]').forEach((field) => {
    field.addEventListener('change', () => field.form?.requestSubmit());
});

/**
 * Rincian di pop up konfirmasi: [data-confirm-details] berisi JSON baris tetap (lihat dialog.js),
 * ditambah isian form bertanda [data-confirm-field="Label"] yang dibaca saat tombol ditekan (mis. isian produk custom).
 */
const confirmDetailsFor = (form) => {
    let details = [];
    try {
        details = JSON.parse(form.dataset.confirmDetails ?? '[]');
    } catch {
        details = [];
    }

    const filledFields = Array.from(form.querySelectorAll('[data-confirm-field]')).map((field, index) => ({
        label: field.dataset.confirmField,
        value: field.value.trim() || '—',
        divider: index === 0,
    }));

    const insertAt = Number(form.dataset.confirmFieldsAfter ?? details.length);

    return [...details.slice(0, insertAt), ...filledFields, ...details.slice(insertAt)];
};

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (form.dataset.confirmed === 'true') {
            delete form.dataset.confirmed;
            return;
        }

        event.preventDefault();

        /** Form hapus (method DELETE) otomatis memakai tombol merah "Hapus". Bisa ditimpa lewat data-confirm-label / data-confirm-tone. */
        const isDelete = form.querySelector('input[name="_method"]')?.value.toUpperCase() === 'DELETE';
        const confirmed = await confirmDialog(form.dataset.confirm, {
            title: form.dataset.confirmTitle,
            details: confirmDetailsFor(form),
            note: form.dataset.confirmNote,
            confirmLabel: form.dataset.confirmLabel ?? (isDelete ? 'Hapus' : 'Ya, lanjutkan'),
            tone: form.dataset.confirmTone ?? (isDelete ? 'danger' : 'primary'),
        });

        if (confirmed) {
            form.dataset.confirmed = 'true';
            form.requestSubmit(event.submitter?.form === form ? event.submitter : undefined);
        }
    });
});

/**
 * Pilihan durasi di halaman produk: harga & tombol beli pilihan terpilih yang tampil,
 * dan rincian pop up konfirmasi ikut pilihan itu.
 */
document.querySelectorAll('[data-purchase-form]').forEach((form) => {
    const optionInputs = form.querySelectorAll('[data-purchase-option]');

    const showSelectedOption = () => {
        const selected = form.querySelector('[data-purchase-option]:checked');

        if (!selected) {
            return;
        }

        form.querySelectorAll('[data-option-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.optionPanel !== selected.value;
        });
        form.querySelectorAll('[data-option-action]').forEach((action) => {
            action.hidden = action.dataset.optionAction !== selected.value;
        });
        form.dataset.confirmDetails = selected.dataset.confirmDetails;
        form.dataset.confirmLabel = selected.dataset.confirmLabel;

        /** Harga yang dilihat pemain ikut dikirim; server menolak kalau harga upgrade berubah sebelum bayar. */
        const expectedPrice = form.querySelector('[data-expected-price]:not([data-purchase-option])');
        if (expectedPrice && selected.dataset.expectedPrice !== undefined) {
            expectedPrice.value = selected.dataset.expectedPrice;
        }
    };

    optionInputs.forEach((input) => input.addEventListener('change', showSelectedOption));
});

/**
 * Toolbar format kecil (tebal/miring/coret) untuk textarea "satu per baris", mis. benefit produk di admin.
 * Tiap baris yang dipilih dibungkus sendiri, karena satu baris = satu benefit.
 */
document.querySelectorAll('[data-format-toolbar]').forEach((toolbar) => {
    const textarea = document.getElementById(toolbar.dataset.formatToolbar);

    if (!textarea) {
        return;
    }

    const wrapSelection = (button) => {
        const marker = button.dataset.formatWrap;
        const { selectionStart: start, selectionEnd: end, value } = textarea;
        const selected = value.slice(start, end);
        const wrapped = selected === ''
            ? `${marker}${button.dataset.formatPlaceholder}${marker}`
            : selected.split('\n').map((line) => (line.trim() === '' ? line : `${marker}${line}${marker}`)).join('\n');

        textarea.focus();
        textarea.setRangeText(wrapped, start, end, 'end');

        if (selected === '') {
            textarea.setSelectionRange(start + marker.length, start + wrapped.length - marker.length);
        }
    };

    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-format-wrap]');
        if (button) {
            wrapSelection(button);
        }
    });

    textarea.addEventListener('keydown', (event) => {
        const shortcut = { b: '**', i: '*' }[event.key.toLowerCase()];
        const button = shortcut && toolbar.querySelector(`[data-format-wrap="${CSS.escape(shortcut)}"]`);

        if ((event.ctrlKey || event.metaKey) && button) {
            event.preventDefault();
            wrapSelection(button);
        }
    });
});

/**
 * Isian warna di form beli produk custom: color picker <-> input hex saling sinkron.
 */
document.querySelectorAll('[data-purchase-form] [data-color-field]').forEach((field) => {
    const picker = field.querySelector('[data-color-picker]');
    const text = field.querySelector('[data-color-text]');

    picker.addEventListener('input', () => {
        text.value = picker.value;
    });
    text.addEventListener('input', () => {
        if (/^#[0-9a-fA-F]{6}$/.test(text.value)) {
            picker.value = text.value;
        }
    });
});

/**
 * Top up Coin jumlah custom: mengetik jumlah otomatis memilih "Jumlah lain", total Rupiah dihitung langsung
 * (kurs sama dengan App\CustomCoinTopUp::PRICE_PER_COIN).
 */
document.querySelectorAll('[data-custom-topup]').forEach((card) => {
    const choice = card.querySelector('[data-custom-topup-choice]');
    const input = card.querySelector('[data-custom-topup-coins]');
    const total = card.querySelector('[data-custom-topup-total]');
    const pricePerCoin = Number(card.dataset.pricePerCoin);
    const minCoins = Number(card.dataset.minCoins);
    const maxCoins = Number(card.dataset.maxCoins);

    const update = () => {
        const coins = Math.max(parseInt(input.value, 10) || 0, 0);
        total.textContent = `Rp${(coins * pricePerCoin).toLocaleString('id-ID')}`;
    };

    input.addEventListener('focus', () => {
        choice.checked = true;
    });
    // Hanya angka, panjangnya tidak lebih dari angka maksimal, dan tidak bisa melewati maksimal (langsung jadi maksimal).
    input.addEventListener('input', () => {
        choice.checked = true;
        const digits = input.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, String(maxCoins).length);
        input.value = digits !== '' && Number(digits) > maxCoins ? String(maxCoins) : digits;
        update();
    });

    // Jumlah di luar batas: tampilkan pop up dan jangan kirim form (server tetap memeriksa ulang).
    choice.form?.addEventListener('submit', async (event) => {
        if (!choice.checked) {
            return;
        }

        const coins = Number(input.value);
        const formatCoins = (value) => value.toLocaleString('id-ID');
        const problem =
            input.value.trim() === '' ? 'Isi jumlah Coin yang mau dibeli.'
            : !Number.isInteger(coins) ? 'Jumlah Coin harus angka bulat.'
            : coins < minCoins ? `Minimal ${formatCoins(minCoins)} Coin.`
            : coins > maxCoins ? `Maksimal ${formatCoins(maxCoins)} Coin.`
            : null;

        if (problem) {
            event.preventDefault();
            await alertDialog(`${problem} Jumlah lain bisa diisi ${formatCoins(minCoins)}–${formatCoins(maxCoins)} Coin.`, { title: 'Jumlah Coin belum sesuai' });
            input.focus();
        }
    });
});

/**
 * Gallery: [data-gallery-filter] menyaring [data-gallery-item] per album; [data-gallery-open] membuka lightbox
 * (<dialog>) berisi foto atau video YouTube. Panah kiri/kanan (tombol & keyboard) pindah ke item lain yang tampil.
 */
document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const items = [...gallery.querySelectorAll('[data-gallery-item]')];
    const filters = gallery.querySelectorAll('[data-gallery-filter]');
    const emptyState = gallery.querySelector('[data-gallery-empty]');

    filters.forEach((filter) => {
        filter.addEventListener('click', () => {
            const album = filter.dataset.galleryFilter;
            filters.forEach((other) => other.setAttribute('aria-pressed', String(other === filter)));
            items.forEach((item) => {
                item.hidden = album !== '' && item.dataset.album !== album;
            });
            emptyState.classList.toggle('hidden', items.some((item) => !item.hidden));
        });
    });

    const dialog = document.createElement('dialog');
    dialog.className =
        'm-auto w-[calc(100%-1.5rem)] max-w-5xl overflow-visible bg-transparent p-0 text-white backdrop:bg-ink-950/90 backdrop:backdrop-blur-sm';
    dialog.innerHTML = `
        <div class="relative">
            <div class="overflow-hidden rounded-2xl bg-ink-950 ring-1 ring-white/10" data-lightbox-media></div>
            <div class="mt-3 flex items-start justify-between gap-4 px-1">
                <div class="min-w-0">
                    <p class="font-display text-xl" data-lightbox-title></p>
                    <p class="mt-0.5 text-sm text-iron-300" data-lightbox-description></p>
                    <p class="mt-1 flex items-center gap-1.5 text-xs text-iron-400" data-lightbox-meta></p>
                </div>
                <p class="shrink-0 text-xs text-iron-500" data-lightbox-counter></p>
            </div>
            <button type="button" class="absolute -top-3 -right-3 grid size-10 place-items-center rounded-full bg-ink-900 text-white ring-1 ring-white/15 hover:bg-ink-700" data-lightbox-close aria-label="Tutup">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-5" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
            </button>
            <button type="button" class="absolute top-1/2 left-2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-ink-950/70 text-white ring-1 ring-white/15 backdrop-blur hover:bg-ink-900 sm:-left-14" data-lightbox-prev aria-label="Sebelumnya">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <button type="button" class="absolute top-1/2 right-2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-ink-950/70 text-white ring-1 ring-white/15 backdrop-blur hover:bg-ink-900 sm:-right-14" data-lightbox-next aria-label="Berikutnya">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </button>
        </div>`;
    document.body.append(dialog);

    const media = dialog.querySelector('[data-lightbox-media]');
    let visibleButtons = [];
    let currentIndex = 0;

    const show = (index) => {
        currentIndex = (index + visibleButtons.length) % visibleButtons.length;
        const button = visibleButtons[currentIndex];
        const { type, src, youtube, title, description, player, meta } = button.dataset;

        media.replaceChildren();
        if (type === 'video' && youtube) {
            const frame = document.createElement('iframe');
            frame.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(youtube)}?autoplay=1&rel=0`;
            frame.title = title;
            frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            frame.allowFullscreen = true;
            frame.className = 'aspect-video w-full';
            media.append(frame);
        } else if (src) {
            const image = document.createElement('img');
            image.src = src;
            image.alt = title;
            image.className = 'mx-auto max-h-[75vh] w-auto object-contain';
            media.append(image);
        } else {
            // Data contoh tanpa gambar: tampilkan kotak contohnya dalam ukuran besar.
            const placeholder = button.querySelector('[data-gallery-media]').firstElementChild.cloneNode(true);
            placeholder.classList.remove('group-hover:scale-105');
            placeholder.classList.add('max-h-[75vh]');
            media.append(placeholder);
        }

        dialog.querySelector('[data-lightbox-title]').textContent = title;
        const descriptionText = dialog.querySelector('[data-lightbox-description]');
        descriptionText.textContent = description;
        descriptionText.hidden = !description;
        dialog.querySelector('[data-lightbox-meta]').textContent = player ? `oleh ${player} · ${meta}` : meta;
        dialog.querySelector('[data-lightbox-counter]').textContent = `${currentIndex + 1} / ${visibleButtons.length}`;

        const hasSiblings = visibleButtons.length > 1;
        dialog.querySelector('[data-lightbox-prev]').hidden = !hasSiblings;
        dialog.querySelector('[data-lightbox-next]').hidden = !hasSiblings;
    };

    gallery.querySelectorAll('[data-gallery-open]').forEach((button) => {
        button.addEventListener('click', () => {
            visibleButtons = items.filter((item) => !item.hidden).map((item) => item.querySelector('[data-gallery-open]'));
            show(visibleButtons.indexOf(button));
            dialog.showModal();
        });
    });

    dialog.querySelector('[data-lightbox-prev]').addEventListener('click', () => show(currentIndex - 1));
    dialog.querySelector('[data-lightbox-next]').addEventListener('click', () => show(currentIndex + 1));
    dialog.querySelector('[data-lightbox-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft') {
            show(currentIndex - 1);
        } else if (event.key === 'ArrowRight') {
            show(currentIndex + 1);
        }
    });
    // Tutup = hentikan video yang sedang diputar.
    dialog.addEventListener('close', () => media.replaceChildren());
});

/**
 * [data-alert-dialog="pesan"] (mis. error validasi atau pembayaran berhasil) langsung tampil sebagai pop up saat halaman dibuka.
 * data-alert-title = judul, data-alert-icon = warning (bawaan) | error | success.
 */
document.querySelectorAll('[data-alert-dialog]').forEach((element) => {
    alertDialog(element.dataset.alertDialog, { title: element.dataset.alertTitle || undefined, icon: element.dataset.alertIcon || undefined });
});

/**
 * [data-copy="teks"] menyalin teks ke clipboard (mis. kode pesanan), label tombol berubah sebentar.
 */
document.querySelectorAll('[data-copy]').forEach((button) => {
    const label = button.querySelector('[data-copy-label]');
    const originalLabel = label?.textContent;

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            if (label) {
                label.textContent = 'Tersalin!';
                setTimeout(() => {
                    label.textContent = originalLabel;
                }, 1500);
            }
        } catch {
            showCopyDialog('Salin teks ini secara manual:', button.dataset.copy);
        }
    });
});

/**
 * Form produk admin: [data-product-category] memilih kategori, lalu hanya fieldset [data-type-fields]
 * yang cocok dengan tipe kategorinya yang tampil & terkirim (fieldset lain di-disable).
 */
document.querySelectorAll('[data-product-form]').forEach((form) => {
    const categorySelect = form.querySelector('[data-product-category]');
    const typeFieldsets = form.querySelectorAll('[data-type-fields]');

    const showFieldsForSelectedCategory = () => {
        const selectedType = categorySelect.selectedOptions[0]?.dataset.displayType;
        typeFieldsets.forEach((fieldset) => {
            const isMatch = fieldset.dataset.typeFields === selectedType;
            fieldset.hidden = !isMatch;
            fieldset.disabled = !isMatch;
        });

        // Paket selalu dikirim otomatis: pilihan cara pengiriman disembunyikan, command jadi "command tambahan".
        form.querySelectorAll('[data-hide-for-type]').forEach((element) => {
            element.hidden = element.dataset.hideForType === selectedType;
        });
        form.querySelectorAll('[data-show-for-type]').forEach((element) => {
            element.hidden = element.dataset.showForType !== selectedType;
        });
        if (selectedType === 'bundle') {
            const automaticMode = form.querySelector('[data-fulfillment-mode][value="automatic"]');
            if (automaticMode && !automaticMode.checked) {
                automaticMode.checked = true;
                automaticMode.dispatchEvent(new Event('change'));
            }
        }
    };

    categorySelect?.addEventListener('change', showFieldsForSelectedCategory);

    // Isi paket: tambah/hapus baris (selalu ada minimal satu baris, maks. data-max-items), total harga satuan ikut dihitung.
    form.querySelectorAll('[data-bundle-items]').forEach((section) => {
        const list = section.querySelector('[data-bundle-item-list]');
        const template = section.querySelector('[data-bundle-item-template]');
        const addButton = section.querySelector('[data-bundle-item-add]');
        const total = section.querySelector('[data-bundle-total]');
        const maxItems = Number(section.dataset.maxItems);

        const refresh = () => {
            const selects = list.querySelectorAll('[data-bundle-item-select]');
            const sum = [...selects].reduce((carry, select) => carry + (Number(select.selectedOptions[0]?.dataset.price) || 0), 0);
            total.textContent = sum.toLocaleString('id-ID');
            addButton.disabled = selects.length >= maxItems;
        };

        addButton.addEventListener('click', () => {
            list.insertAdjacentHTML('beforeend', template.innerHTML);
            list.lastElementChild?.querySelector('select')?.focus();
            refresh();
        });
        list.addEventListener('click', (event) => {
            const row = event.target.closest('[data-bundle-item-remove]')?.closest('[data-bundle-item-row]');
            if (!row) {
                return;
            }
            if (list.children.length > 1) {
                row.remove();
            } else {
                row.querySelector('select').value = '';
            }
            refresh();
        });
        list.addEventListener('change', refresh);
    });

    // Kategori berpilihan durasi: harga & command per durasi menggantikan harga & command tunggal.
    const durationPanels = form.querySelectorAll('[data-duration-panel]');
    const singlePricingFields = form.querySelectorAll('[data-pricing-single]');
    const durationsNote = form.querySelector('[data-pricing-durations-note]');

    const showPricingForSelectedCategory = () => {
        const selectedOption = categorySelect.selectedOptions[0];
        const usesDurations = selectedOption?.dataset.durationOptions === '1';

        durationPanels.forEach((panel) => {
            const isMatch = panel.dataset.durationPanel === selectedOption?.value;
            panel.hidden = !isMatch;
            panel.disabled = !isMatch;
        });
        singlePricingFields.forEach((fieldset) => {
            fieldset.hidden = usesDurations;
            fieldset.disabled = usesDurations;
        });
        if (durationsNote) {
            durationsNote.hidden = !usesDurations;
        }
    };

    categorySelect?.addEventListener('change', showPricingForSelectedCategory);

    // Color picker <-> input hex saling sinkron, dan ikut mewarnai preview tag.
    const tagPreview = form.querySelector('[data-tag-preview]');
    form.querySelectorAll('[data-color-field]').forEach((field) => {
        const picker = field.querySelector('[data-color-picker]');
        const text = field.querySelector('[data-color-text]');
        const isInsideTagFields = field.closest('[data-type-fields="cosmetic"]');

        const applyColor = (color) => {
            if (tagPreview && isInsideTagFields) {
                tagPreview.style.color = color;
            }
        };

        picker.addEventListener('input', () => {
            text.value = picker.value;
            applyColor(picker.value);
        });
        text.addEventListener('input', () => {
            if (/^#[0-9a-fA-F]{6}$/.test(text.value)) {
                picker.value = text.value;
                applyColor(text.value);
            }
        });
    });

    form.querySelector('[data-tag-preview-text]')?.addEventListener('input', (event) => {
        tagPreview.textContent = event.target.value || '[Tag]';
    });
});

/**
 * Diskon produk admin: pilihan [data-discount-type] (tanpa / Coin / persen) + [data-discount-value],
 * menghitung harga bayar secara langsung. Rumus sama dengan App\DiscountType::discountCoins().
 */
document.querySelectorAll('[data-discount]').forEach((section) => {
    const priceInput = section.querySelector('[data-discount-price]');
    const typeInputs = section.querySelectorAll('[data-discount-type]');
    const valueField = section.querySelector('[data-discount-value-field]');
    const valueInput = section.querySelector('[data-discount-value]');
    const unit = section.querySelector('[data-discount-unit]');
    const original = section.querySelector('[data-discount-original]');
    const final = section.querySelector('[data-discount-final]');

    const update = () => {
        const type = section.querySelector('[data-discount-type]:checked')?.value ?? '';
        const price = Math.max(parseInt(priceInput.value, 10) || 0, 0);
        const value = Math.max(parseInt(valueInput.value, 10) || 0, 0);
        const rawDiscount = type === 'percent' ? Math.round((price * value) / 100) : type === 'fixed' ? value : 0;
        const discount = Math.min(rawDiscount, price);

        valueField.hidden = type === '';
        unit.textContent = type === 'percent' ? '%' : 'Coin';
        valueInput.max = type === 'percent' ? '99' : '';
        original.hidden = discount <= 0;
        original.textContent = `${price.toLocaleString('id-ID')} Coin`;
        final.textContent = (price - discount).toLocaleString('id-ID');
    };

    [priceInput, valueInput, ...typeInputs].forEach((input) => input.addEventListener('input', update));
    typeInputs.forEach((input) => input.addEventListener('change', update));
});

/**
 * Upload gambar produk: [data-image-input] menampilkan preview file terpilih di [data-image-preview];
 * centang [data-image-remove] meredupkan gambar lama (dan batal bila memilih file baru).
 */
document.querySelectorAll('[data-image-upload]').forEach((field) => {
    const input = field.querySelector('[data-image-input]');
    const preview = field.querySelector('[data-image-preview]');
    const placeholder = field.querySelector('[data-image-placeholder]');
    const filename = field.querySelector('[data-image-filename]');
    const removeCheckbox = field.querySelector('[data-image-remove]');
    let objectUrl = null;

    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) {
            return;
        }

        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
        }
        objectUrl = URL.createObjectURL(file);
        preview.src = objectUrl;
        preview.classList.remove('hidden', 'opacity-30');
        placeholder?.classList.add('hidden');
        filename.textContent = file.name;

        if (removeCheckbox) {
            removeCheckbox.checked = false;
        }
    });

    removeCheckbox?.addEventListener('change', () => {
        preview.classList.toggle('opacity-30', removeCheckbox.checked);
    });
});

/**
 * Pengiriman produk admin: [data-fulfillment-mode] memilih panel [data-fulfillment-panel] yang aktif
 * (panel lain disembunyikan & di-disable). Isian custom bisa ditambah dari <template> dan dihapus per baris.
 */
document.querySelectorAll('[data-fulfillment]').forEach((section) => {
    const modeInputs = section.querySelectorAll('[data-fulfillment-mode]');
    const panels = section.querySelectorAll('[data-fulfillment-panel]');

    const showSelectedPanel = () => {
        const selectedMode = section.querySelector('[data-fulfillment-mode]:checked')?.value;
        panels.forEach((panel) => {
            const isSelected = panel.dataset.fulfillmentPanel === selectedMode;
            panel.hidden = !isSelected;
            panel.disabled = !isSelected;
        });
    };
    modeInputs.forEach((input) => input.addEventListener('change', showSelectedPanel));

    const list = section.querySelector('[data-custom-field-list]');
    const template = section.querySelector('[data-custom-field-template]');
    const addButton = section.querySelector('[data-custom-field-add]');
    let nextIndex = Number(addButton?.dataset.nextIndex ?? 0);

    addButton?.addEventListener('click', () => {
        list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        list.lastElementChild?.querySelector('input[type="text"]')?.focus();
    });

    list?.addEventListener('click', (event) => {
        event.target.closest('[data-custom-field-remove]')?.closest('[data-custom-field-row]')?.remove();
    });
});

/**
 * Form banner promo admin: [data-banner-input="kolom"] mengisi [data-banner-text="kolom"] di preview,
 * pilihan warna/ikon mengganti data-tone / ikon badge, dan gambar terpilih langsung tampil beserta cek rasionya.
 */
document.querySelectorAll('[data-banner-form]').forEach((form) => {
    const preview = form.querySelector('[data-banner-preview]');
    const badge = preview.querySelector('[data-banner-badge]');
    const cta = preview.querySelector('[data-banner-cta]');
    const layout = preview.querySelector('[data-banner-layout]');
    const imageBox = preview.querySelector('[data-banner-image-box]');
    const image = preview.querySelector('[data-banner-image]');
    const valueOf = (name) => form.querySelector(`[data-banner-input="${name}"]`)?.value.trim() ?? '';

    // Judul selalu tampil; teks badge & tombol disembunyikan lewat pembungkusnya; sisanya hilang bila kosong.
    const alwaysVisible = ['title', 'badge_text', 'cta_label'];
    const updateTexts = () => {
        form.querySelectorAll('[data-banner-input]').forEach((input) => {
            const name = input.dataset.bannerInput;
            const target = preview.querySelector(`[data-banner-text="${name}"]`);
            if (!target) {
                return;
            }
            const value = input.value.trim() || input.dataset.bannerFallback || '';
            target.textContent = value;
            if (!alwaysVisible.includes(name)) {
                target.classList.toggle('hidden', value === '');
            }
        });
        badge.classList.toggle('hidden', valueOf('badge_text') === '');
        cta.classList.toggle('hidden', valueOf('cta_label') === '' || valueOf('cta_url') === '');
    };
    form.querySelectorAll('[data-banner-input]').forEach((input) => input.addEventListener('input', updateTexts));

    form.querySelectorAll('[data-banner-tone-input]').forEach((input) =>
        input.addEventListener('change', () => {
            const target = input.dataset.bannerToneInput === 'badge' ? badge : preview;
            target.dataset.tone = input.value;
        }),
    );

    form.querySelectorAll('[data-banner-badge-icon-input]').forEach((input) =>
        input.addEventListener('change', () => {
            badge.querySelectorAll('[data-banner-badge-icon]').forEach((icon) => {
                icon.classList.toggle('hidden', icon.dataset.bannerBadgeIcon !== input.value);
            });
        }),
    );

    // Gambar: preview kecil di kolom upload + preview banner, beserta ukuran & kecocokan rasio.
    const upload = form.querySelector('[data-banner-image-upload]');
    const fileInput = upload.querySelector('[data-banner-image-input]');
    const uploadPreview = upload.querySelector('[data-banner-upload-preview]');
    const placeholder = upload.querySelector('[data-banner-upload-placeholder]');
    const info = upload.querySelector('[data-banner-image-info]');
    const removeCheckbox = upload.querySelector('[data-banner-image-remove]');
    const recommendedRatio = Number(upload.dataset.recommendedRatio);
    const originalSrc = image.getAttribute('src') || '';
    let objectUrl = null;

    const showImage = (src) => {
        const hasImage = src !== '';
        layout.dataset.hasImage = String(hasImage);
        imageBox.classList.toggle('@2xl:block', hasImage);
        if (hasImage) {
            image.src = src;
        }
    };

    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        if (!file) {
            return;
        }
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
        }
        objectUrl = URL.createObjectURL(file);
        uploadPreview.src = objectUrl;
        uploadPreview.classList.remove('hidden', 'opacity-30');
        placeholder.classList.add('hidden');
        if (removeCheckbox) {
            removeCheckbox.checked = false;
        }
        showImage(objectUrl);

        uploadPreview.onload = () => {
            const { naturalWidth: width, naturalHeight: height } = uploadPreview;
            const ratio = width / height;
            const fits = Math.abs(ratio - recommendedRatio) / recommendedRatio <= 0.2;
            const sizeMb = (file.size / 1024 / 1024).toFixed(1);
            info.innerHTML = '';
            const summary = document.createElement('span');
            summary.textContent = `${file.name} · ${width}×${height} px · rasio ${ratio.toFixed(2)}:1 · ${sizeMb} MB — `;
            const verdict = document.createElement('strong');
            verdict.className = fits ? 'text-emerald-400' : 'text-gold-300';
            verdict.textContent = fits
                ? 'rasio pas ✓'
                : ratio < recommendedRatio
                  ? 'terlalu tinggi, gambar akan tampil lebih kecil'
                  : 'terlalu lebar, gambar akan tampil lebih pendek';
            info.append(summary, verdict);
            if (file.size > 2 * 1024 * 1024) {
                const warning = document.createElement('strong');
                warning.className = 'block text-red-400';
                warning.textContent = 'Ukuran file lebih dari 2 MB — kecilkan dulu sebelum disimpan.';
                info.append(warning);
            }
        };
    });

    removeCheckbox?.addEventListener('change', () => {
        uploadPreview.classList.toggle('opacity-30', removeCheckbox.checked);
        showImage(removeCheckbox.checked ? '' : originalSrc);
    });
});

/**
 * Tombol suka ([data-like-form]): kirim lewat fetch supaya halaman tidak reload.
 * Belum masuk nickname (401) → diarahkan ke form nickname.
 */
document.querySelectorAll('[data-like-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        const count = form.querySelector('[data-like-count]');
        button.disabled = true;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const data = await response.json().catch(() => ({}));

            if (response.status === 401 && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            if (!response.ok) {
                return;
            }

            button.setAttribute('aria-pressed', String(data.liked));
            button.title = data.liked ? 'Batal suka' : 'Suka';
            count.textContent = data.count;
        } finally {
            button.disabled = false;
        }
    });
});

/**
 * Penghitung karakter: [data-char-count] (textarea ber-maxlength) → [data-char-counter] di form yang sama.
 */
document.querySelectorAll('[data-char-count]').forEach((textarea) => {
    const counter = textarea.form?.querySelector('[data-char-counter]');
    if (!counter) {
        return;
    }
    const update = () => {
        counter.textContent = textarea.value.length;
    };
    textarea.addEventListener('input', update);
    update();
});

/**
 * Form berita admin: pilihan Draft menyembunyikan isian waktu terbit.
 */
document.querySelectorAll('[data-publish-status]').forEach((radio) => {
    const dateField = radio.form?.querySelector('[data-publish-date]');
    radio.addEventListener('change', () => {
        if (dateField) {
            dateField.hidden = radio.value === 'draft';
        }
    });
});

/**
 * Editor Markdown berita admin: toolbar format, upload gambar (disisipkan sebagai ![](url)), dan tab Preview.
 */
document.querySelectorAll('[data-markdown-editor]').forEach((editor) => {
    const textarea = editor.querySelector('[data-editor-input]');
    const preview = editor.querySelector('[data-editor-preview]');
    const toolbar = editor.querySelector('[data-editor-toolbar]');
    const message = editor.querySelector('[data-editor-message]');
    const imageInput = editor.querySelector('[data-editor-image]');
    const csrfToken = editor.closest('form').querySelector('input[name="_token"]').value;

    const insert = (before, after = '', placeholder = '') => {
        const { selectionStart: start, selectionEnd: end, value } = textarea;
        const selected = value.slice(start, end) || placeholder;
        textarea.setRangeText(before + selected + after, start, end, 'end');
        textarea.focus();
        textarea.setSelectionRange(start + before.length, start + before.length + selected.length);
        textarea.dispatchEvent(new Event('input'));
    };

    /** Awali setiap baris terpilih (atau baris kursor) dengan prefix, mis. "- " atau "> ". */
    const prefixLines = (prefixFor) => {
        const { value } = textarea;
        const lineStart = value.lastIndexOf('\n', textarea.selectionStart - 1) + 1;
        const lineEnd = value.indexOf('\n', textarea.selectionEnd);
        const end = lineEnd === -1 ? value.length : lineEnd;
        const lines = value.slice(lineStart, end).split('\n').map((line, index) => prefixFor(index) + line);
        textarea.setRangeText(lines.join('\n'), lineStart, end, 'end');
        textarea.focus();
    };

    const actions = {
        bold: () => insert('**', '**', 'teks tebal'),
        italic: () => insert('*', '*', 'teks miring'),
        heading: () => prefixLines(() => '## '),
        list: () => prefixLines(() => '- '),
        ordered: () => prefixLines((index) => `${index + 1}. `),
        quote: () => prefixLines(() => '> '),
        link: async () => {
            const url = await promptDialog('Alamat link', { value: 'https://', placeholder: 'https://…', confirmLabel: 'Sisipkan' });
            if (url && url !== 'https://') {
                insert('[', `](${url})`, 'teks link');
            }
        },
    };

    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-md]');
        if (button) {
            actions[button.dataset.md]?.();
        }
    });

    imageInput.addEventListener('change', async () => {
        const file = imageInput.files[0];
        if (!file) {
            return;
        }
        const body = new FormData();
        body.append('image', file);
        message.textContent = 'Mengupload gambar…';

        try {
            const response = await fetch(editor.dataset.uploadUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body,
            });
            const data = await response.json();
            if (!response.ok) {
                message.textContent = data.errors?.image?.[0] ?? 'Upload gagal.';
                return;
            }
            insert(`\n![${file.name.replace(/\.[^.]+$/, '')}](${data.url})\n`);
            message.textContent = 'Gambar disisipkan ✓';
        } catch {
            message.textContent = 'Upload gagal, coba lagi.';
        } finally {
            imageInput.value = '';
        }
    });

    editor.querySelectorAll('[data-editor-tab]').forEach((tab) => {
        tab.addEventListener('click', async () => {
            const isPreview = tab.dataset.editorTab === 'preview';
            editor.querySelectorAll('[data-editor-tab]').forEach((other) => other.setAttribute('aria-selected', String(other === tab)));
            textarea.hidden = isPreview;
            toolbar.classList.toggle('invisible', isPreview);
            preview.hidden = !isPreview;

            if (isPreview) {
                preview.innerHTML = '<p class="text-iron-500">Memuat preview…</p>';
                const response = await fetch(editor.dataset.previewUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ body: textarea.value }),
                });
                const data = await response.json().catch(() => ({}));
                preview.innerHTML = data.html || '<p class="text-iron-500">Belum ada isi.</p>';
            }
        });
    });
});

/*
 * Top up Coin: buka popup QRIS Midtrans Snap. Callback hanya me-reload halaman —
 * server yang mengecek status ke Midtrans sebelum Coin ditambahkan.
 */
document.querySelectorAll('[data-snap-checkout]').forEach((checkout) => {
    const button = checkout.querySelector('[data-snap-pay]');
    const token = checkout.dataset.snapToken;
    const reload = () => window.location.reload();

    const openPayment = () => {
        if (!window.snap) {
            return;
        }

        window.snap.pay(token, {
            onSuccess: reload,
            onPending: reload,
            onError: reload,
            onClose: () => {},
        });
    };

    button?.addEventListener('click', openPayment);

    if (checkout.hasAttribute('data-snap-auto-open')) {
        openPayment();
    }
});

/* Form paket Coin (admin): tampilkan kurs Rupiah per Coin saat jumlah/harga diketik. */
document.querySelectorAll('[data-coin-package-form]').forEach((form) => {
    const amountInput = form.querySelector('[data-coin-amount]');
    const priceInput = form.querySelector('[data-coin-price]');
    const rate = form.querySelector('[data-coin-rate]');
    const formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

    const updateRate = () => {
        const coins = Number(amountInput.value);
        const price = Number(priceInput.value);
        rate.textContent = coins > 0 && price > 0 ? `Rp${formatter.format(price / coins)}` : '—';
    };

    amountInput.addEventListener('input', updateRate);
    priceInput.addEventListener('input', updateRate);
});

/**
 * Form bagian Rules admin: pilihan jenis menampilkan panel yang sesuai (panel lain dinonaktifkan supaya tidak terkirim),
 * baris aturan bisa ditambah, dihapus, dan dinaikkan/diturunkan. Nomor 1, 2, … di tiap baris ikut diperbarui.
 */
document.querySelectorAll('[data-rule-form]').forEach((form) => {
    const panels = form.querySelectorAll('[data-rule-panel]');
    const list = form.querySelector('[data-rule-list]');
    const template = form.querySelector('[data-rule-template]');
    const addButton = form.querySelector('[data-rule-add]');
    let nextIndex = Number(addButton?.dataset.nextIndex ?? 0);

    const renumber = () => {
        list?.querySelectorAll('[data-rule-row]').forEach((row, position) => {
            const number = row.querySelector('[data-rule-number]');
            if (number) {
                number.textContent = `${position + 1}.`;
            }
        });
    };

    form.querySelectorAll('[data-rule-type]').forEach((input) => input.addEventListener('change', () => {
        panels.forEach((panel) => {
            const isSelected = panel.dataset.rulePanel === input.value;
            panel.hidden = !isSelected;
            panel.disabled = !isSelected;
        });
    }));

    addButton?.addEventListener('click', () => {
        list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        list.lastElementChild?.querySelector('textarea')?.focus();
        renumber();
    });

    list?.addEventListener('click', (event) => {
        const row = event.target.closest('[data-rule-row]');
        if (!row) {
            return;
        }

        if (event.target.closest('[data-rule-remove]')) {
            row.remove();
        }

        const direction = event.target.closest('[data-rule-move]')?.dataset.ruleMove;
        if (direction === 'up' && row.previousElementSibling) {
            row.previousElementSibling.before(row);
        } else if (direction === 'down' && row.nextElementSibling) {
            row.nextElementSibling.after(row);
        }

        renumber();
    });

    renumber();
});

/*
 * Efek ketik: teks asli dipecah per huruf. Pembaca layar tetap membaca kalimat utuh lewat aria-label.
 * Pengguna yang memilih "kurangi animasi" langsung melihat teks lengkap.
 */
document.querySelectorAll('[data-typewriter]').forEach((element) => {
    const text = element.textContent.trim();

    if (text === '' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const characters = Array.from(text).map((character) => {
        const span = document.createElement('span');
        span.className = 'typewriter-char';
        span.setAttribute('aria-hidden', 'true');
        span.textContent = character;

        return span;
    });

    element.setAttribute('aria-label', text);
    element.replaceChildren(...characters);

    const millisecondsPerCharacter = 60;
    let typedCount = 0;

    const typeNextCharacter = () => {
        characters[typedCount - 1]?.classList.remove('has-caret');
        characters[typedCount].classList.add('is-typed', 'has-caret');
        typedCount++;

        if (typedCount < characters.length) {
            window.setTimeout(typeNextCharacter, millisecondsPerCharacter);
        }
    };

    window.setTimeout(typeNextCharacter, 400);
});

/*
 * Section beranda muncul pelan saat discroll sampai. Tanpa JS atau dengan "kurangi animasi", semua langsung tampil.
 */
const revealSections = document.querySelectorAll('[data-reveal]');

if (revealSections.length > 0 && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const revealObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    revealObserver.unobserve(entry.target);
                }
            });
        },
        { rootMargin: '0px 0px -10% 0px' },
    );

    revealSections.forEach((section) => {
        section.classList.add('reveal-pending');
        revealObserver.observe(section);
    });
}
