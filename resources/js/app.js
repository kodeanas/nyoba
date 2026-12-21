import { alertDialog, confirmDialog, lockedAlertDialog, promptDialog, showCopyDialog } from './dialog';

/**
 * Carousel sederhana berbasis scroll-snap.
 * Markup: [data-carousel] > [data-carousel-track] (slide = anak langsung),
 * opsional [data-carousel-prev], [data-carousel-next], [data-carousel-dot].
 * Tambahkan data-carousel-autoplay="false" untuk mematikan autoplay.
 */
const AUTOPLAY_DELAY = 5000;

function setupCarousel(carousel) {
    if (carousel.dataset.carouselReady) {
        return;
    }
    carousel.dataset.carouselReady = 'true';

    const track = carousel.querySelector('[data-carousel-track]');
    const slides = Array.from(track.children);
    const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
    /** Penanda posisi opsional, mis. "2/3" (gallery). */
    const counter = carousel.querySelector('[data-carousel-counter]');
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
        if (counter) {
            counter.textContent = `${index + 1}/${slides.length}`;
        }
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
}

document.querySelectorAll('[data-carousel]').forEach(setupCarousel);

/**
 * Video latar (<x-background-video>): mulai diunduh setelah halaman selesai dimuat supaya logo & teks didahulukan,
 * hanya diputar selama terlihat dan tab aktif. Mode hemat data / kurangi animasi: cukup posternya.
 */
const startBackgroundVideos = () => {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (navigator.connection?.saveData || prefersReducedMotion) {
        return;
    }

    document.querySelectorAll('[data-background-video]').forEach((video) => {
        let isVisible = false;
        const sync = () => {
            if (isVisible && !document.hidden) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        };

        video.addEventListener('playing', () => video.toggleAttribute('data-playing', true), { once: true });
        new IntersectionObserver(([entry]) => {
            isVisible = entry.isIntersecting;
            sync();
        }).observe(video);
        document.addEventListener('visibilitychange', sync);
    });
};

if (document.readyState === 'complete') {
    startBackgroundVideos();
} else {
    window.addEventListener('load', startBackgroundVideos, { once: true });
}

/**
 * Navbar: menempel di atas saat di-scroll ([data-scrolled]). HP/tablet: [data-nav-toggle] membuka/menutup [data-nav-menu].
 * Tertutup otomatis saat klik di luar, tekan Escape, atau layar dilebarkan ke desktop.
 */
document.querySelectorAll('[data-nav]').forEach((nav) => {
    const toggle = nav.querySelector('[data-nav-toggle]');
    const menu = nav.querySelector('[data-nav-menu]');
    const desktopQuery = window.matchMedia('(min-width: 64rem)');

    // Navbar menempel (sticky): tandai saat halaman sudah di-scroll supaya latarnya muncul.
    const markScrolled = () => nav.toggleAttribute('data-scrolled', window.scrollY > 8);
    markScrolled();
    window.addEventListener('scroll', markScrolled, { passive: true });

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
 * Custom balance di halaman produk: pemain mengetik nominal Rupiah, Balance & rincian pop up konfirmasi ikut terhitung.
 * Nominal di luar batas ditolak sebelum pop up muncul (server tetap memvalidasi ulang).
 */
document.querySelectorAll('[data-custom-balance]').forEach((box) => {
    const form = box.closest('form');
    const input = box.querySelector('input[name="custom_price"]');
    const amountOutput = box.querySelector('[data-custom-balance-amount]');
    const hint = box.querySelector('[data-custom-balance-hint]');
    const buttonPrice = form.querySelector('[data-custom-balance-button-price]');
    const rate = Number(box.dataset.rate);
    const min = Number(box.dataset.min);
    const max = Number(box.dataset.max);
    const template = box.dataset.confirmTemplate;
    const formatNumber = (value) => value.toLocaleString('id-ID');
    const rangeText = `Rp${formatNumber(min)} – Rp${formatNumber(max)}`;

    const price = () => Math.floor(Number(input.value) || 0);
    const isValid = () => price() >= min && price() <= max;

    const update = () => {
        const balance = Math.floor((price() * rate) / 1000);
        amountOutput.textContent = `$${formatNumber(isValid() ? balance : 0)}`;
        if (buttonPrice) {
            buttonPrice.textContent = isValid() ? ` · Rp${formatNumber(price())}` : '';
        }
        form.dataset.confirmDetails = template.replaceAll('__BALANCE__', `$${formatNumber(balance)}`).replaceAll('__PRICE__', `Rp${formatNumber(price())}`);
        form.dataset.confirmLabel = `Lanjut bayar Rp${formatNumber(price())}`;
        input.removeAttribute('aria-invalid');
        hint?.classList.remove('text-red-300');
    };

    input.addEventListener('input', update);
    box.querySelectorAll('[data-custom-balance-preset]').forEach((preset) => {
        preset.addEventListener('click', () => {
            input.value = preset.dataset.customBalancePreset;
            update();
        });
    });

    form.addEventListener(
        'submit',
        (event) => {
            if (isValid()) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            input.setAttribute('aria-invalid', 'true');
            if (hint) {
                hint.textContent = `Isi nominal antara ${rangeText}.`;
                hint.classList.add('text-red-300');
            }
            input.focus();
        },
        { capture: true },
    );

    update();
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
 * Gallery (grid gaya profil Instagram): klik kotak → pop up postingan (dimuat lewat ?partial=1 lalu disimpan),
 * URL ikut berubah ke link postingan supaya bisa dibagikan. Di dalam pop up: carousel media, putar video YouTube,
 * like (ikon / klik dua kali media), komentar & balasan lewat fetch, pindah postingan (tombol / panah keyboard).
 * Setelah komentar terkirim muncul pop up terkunci (tombol tutup acak kiri / kanan) sebagai penghambat bot spam.
 */
document.querySelectorAll('[data-gallery]').forEach((gallery) => {
    const tiles = [...gallery.querySelectorAll('[data-gallery-item]')];
    const dialogsContainer = gallery.querySelector('[data-gallery-dialogs]');
    const galleryUrl = gallery.dataset.galleryUrl;

    const readJson = (response) => response.json().catch(() => ({}));
    const postForm = (form) =>
        fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form),
        });

    /** Buka pop up postingan. Belum ada di halaman → ambil dulu dari server. */
    const openPost = async (dialogId, url) => {
        let dialog = document.getElementById(dialogId);

        if (!dialog) {
            const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}partial=1`, { headers: { Accept: 'text/html' } }).catch(() => null);
            if (!response?.ok) {
                window.location.href = url;
                return;
            }
            dialogsContainer.insertAdjacentHTML('beforeend', await response.text());
            dialog = document.getElementById(dialogId);
            setupPost(dialog);
        }

        dialog.showModal();
        history.replaceState(null, '', dialog.dataset.postUrl);
    };

    /** Postingan tetangga di grid halaman ini. */
    const openNeighbour = (dialog, step) => {
        const position = tiles.findIndex((tile) => tile.dataset.galleryOpen === dialog.id);
        const target = tiles[position + step];
        if (position === -1 || !target) {
            return;
        }
        dialog.close();
        openPost(target.dataset.galleryOpen, target.href);
    };

    tiles.forEach((tile) => {
        tile.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) {
                return;
            }
            event.preventDefault();
            openPost(tile.dataset.galleryOpen, tile.href);
        });
    });

    function setupPost(dialog) {
        const carousel = dialog.querySelector('[data-carousel]');
        setupCarousel(carousel);

        // Video: thumbnail diganti pemutar YouTube; saat pop up ditutup dikembalikan supaya video berhenti.
        const playingVideos = [];
        dialog.querySelectorAll('[data-gallery-play]').forEach((button) => {
            button.addEventListener('click', () => {
                const frame = document.createElement('iframe');
                frame.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(button.dataset.galleryPlay)}?autoplay=1&rel=0`;
                frame.title = 'Video';
                frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
                frame.allowFullscreen = true;
                frame.className = 'absolute inset-0 size-full';
                button.replaceWith(frame);
                playingVideos.push([frame, button]);
            });
        });

        dialog.addEventListener('close', () => {
            playingVideos.splice(0).forEach(([frame, button]) => frame.replaceWith(button));
            if (!document.querySelector('[data-gallery-post][open]')) {
                history.replaceState(null, '', galleryUrl);
            }
        });

        // Like: tersimpan per nickname. Belum masuk nickname → diarahkan ke form nickname.
        const likeForm = dialog.querySelector('[data-gallery-like-form]');
        const likeButton = likeForm.querySelector('button');
        const likeCount = dialog.querySelector('[data-gallery-like-count]');
        const sendLike = async () => {
            likeButton.disabled = true;
            try {
                const response = await postForm(likeForm);
                const data = await readJson(response);
                if (response.status === 401 && data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                if (response.ok) {
                    likeButton.setAttribute('aria-pressed', String(data.liked));
                    likeCount.textContent = Number(data.count).toLocaleString('id-ID');
                }
            } finally {
                likeButton.disabled = false;
            }
        };
        likeForm.addEventListener('submit', (event) => {
            event.preventDefault();
            sendLike();
        });

        const heart = dialog.querySelector('[data-gallery-heart]');
        dialog.querySelector('[data-gallery-media]').addEventListener('dblclick', () => {
            heart.animate(
                [
                    { opacity: 0, transform: 'scale(0.5)' },
                    { opacity: 1, transform: 'scale(1.1)', offset: 0.3 },
                    { opacity: 1, transform: 'scale(1)', offset: 0.7 },
                    { opacity: 0, transform: 'scale(1)' },
                ],
                { duration: 800, easing: 'ease-out' },
            );
            if (likeButton.getAttribute('aria-pressed') !== 'true') {
                sendLike();
            }
        });

        // Komentar & balasan.
        const commentForm = dialog.querySelector('[data-gallery-comment-form]');
        const commentInput = dialog.querySelector('[data-gallery-comment-input]');
        const parentInput = dialog.querySelector('[data-gallery-parent-input]');
        const replyingNote = dialog.querySelector('[data-gallery-replying]');
        const commentList = dialog.querySelector('[data-gallery-comments]');

        const setReplyTarget = (parentId, author) => {
            if (!commentForm) {
                return;
            }
            parentInput.value = parentId ?? '';
            replyingNote.classList.toggle('hidden', !parentId);
            replyingNote.classList.toggle('flex', Boolean(parentId));
            dialog.querySelector('[data-gallery-replying-name]').textContent = author ?? '';
            if (parentId && !commentInput.value.startsWith(`@${author}`)) {
                commentInput.value = `@${author} ${commentInput.value}`;
            }
            commentInput.focus();
        };

        dialog.querySelector('[data-gallery-comment-focus]').addEventListener('click', () => {
            if (commentInput) {
                commentInput.focus();
            } else {
                dialog.querySelector('a[href*="/masuk"]')?.click();
            }
        });
        dialog.querySelector('[data-gallery-reply-cancel]')?.addEventListener('click', () => setReplyTarget(null));
        commentList.addEventListener('click', (event) => {
            const replyButton = event.target.closest('[data-gallery-reply]');
            if (replyButton) {
                setReplyTarget(replyButton.dataset.galleryReply, replyButton.dataset.author);
            }
        });

        commentForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (commentInput.value.trim().length < 2) {
                commentInput.focus();
                return;
            }

            const submitButton = commentForm.querySelector('button[type="submit"]');
            submitButton.disabled = true;

            try {
                const response = await postForm(commentForm);
                const data = await readJson(response);

                if (response.status === 401 && data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                if (!response.ok) {
                    const message = data.errors ? Object.values(data.errors)[0][0] : data.message;
                    await alertDialog(message || 'Komentar gagal dikirim. Coba lagi sebentar lagi.', { title: 'Komentar belum terkirim', icon: 'error' });
                    return;
                }

                if (data.html) {
                    const target = data.parent_id
                        ? commentList.querySelector(`[data-comment-id="${data.parent_id}"] [data-gallery-replies]`)
                        : commentList;
                    target.insertAdjacentHTML('beforeend', data.html);
                    target.classList.remove('hidden');
                    dialog.querySelector('[data-gallery-no-comments]')?.classList.add('hidden');
                    target.lastElementChild?.scrollIntoView({ block: 'nearest' });
                }
                commentInput.value = '';
                setReplyTarget(null);
                commentInput.blur();

                await lockedAlertDialog(data.message, {
                    title: data.held ? 'Menunggu tinjauan' : 'Komentar terkirim',
                    icon: data.held ? 'warning' : 'success',
                });
            } finally {
                submitButton.disabled = false;
            }
        });

        // Tutup (tombol X / klik di luar kotak) dan pindah postingan.
        dialog.querySelector('[data-gallery-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });
        dialog.querySelector('[data-gallery-prev]').addEventListener('click', () => openNeighbour(dialog, -1));
        dialog.querySelector('[data-gallery-next]').addEventListener('click', () => openNeighbour(dialog, 1));
        dialog.addEventListener('keydown', (event) => {
            if (event.target.matches('input, textarea') || !['ArrowLeft', 'ArrowRight'].includes(event.key)) {
                return;
            }
            event.preventDefault();
            openNeighbour(dialog, event.key === 'ArrowLeft' ? -1 : 1);
        });
    }

    // Dibuka lewat link postingan: pop up sudah dirender, langsung buka.
    gallery.querySelectorAll('[data-gallery-post]').forEach((dialog) => {
        setupPost(dialog);
        if (dialog.hasAttribute('data-gallery-autoopen')) {
            dialog.showModal();
        }
    });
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

    setUpUpgradePreview(form);

    // Color picker <-> input hex saling sinkron, dan ikut mewarnai preview tag.
    const tagPreviews = form.querySelectorAll('[data-tag-preview]');
    form.querySelectorAll('[data-color-field]').forEach((field) => {
        const picker = field.querySelector('[data-color-picker]');
        const text = field.querySelector('[data-color-text]');
        const isInsideTagFields = field.closest('[data-type-fields="cosmetic"]');

        const applyColor = (color) => {
            if (isInsideTagFields) {
                tagPreviews.forEach((preview) => {
                    preview.style.color = color;
                });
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
        tagPreviews.forEach((preview) => {
            preview.textContent = event.target.value || '[Tag]';
        });
    });

});

/**
 * Proyeksi harga upgrade di form produk rank. Dihitung server (rumus checkout) dari isian yang belum disimpan;
 * respons kosong = kategori terpilih tidak memakai upgrade.
 */
function setUpUpgradePreview(form) {
    const panel = form.querySelector('[data-upgrade-preview]');
    if (!panel) {
        return;
    }

    const body = panel.querySelector('[data-upgrade-preview-body]');
    const relevantField = /^(product_category_id|name|fulfillment_mode|price|discount_type|discount_value|duration_days|type_attributes\[tier\]|duration_prices\[[^\]]+\]\[(price|discount_type_\d+|discount_value)\])$/;
    let timer;
    let request;

    const refresh = async () => {
        request?.abort();
        request = new AbortController();
        const { signal } = request;

        const data = new FormData();
        new FormData(form).forEach((value, name) => {
            if (relevantField.test(name)) {
                data.append(name.replace(/discount_type_\d+/, 'discount_type'), value);
            }
        });
        data.append('product_id', panel.dataset.productId);

        try {
            const response = await fetch(panel.dataset.upgradePreview, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value },
                body: data,
                signal,
            });
            const html = response.ok ? (await response.text()).trim() : '';
            if (signal.aborted) {
                return;
            }

            if (response.ok) {
                body.innerHTML = html;
                panel.hidden = html === '';
            } else {
                body.textContent = response.status === 422 ? 'Isian harga atau diskon belum valid.' : 'Proyeksi gagal dimuat. Muat ulang halaman lalu coba lagi.';
            }
        } catch {
            if (!signal.aborted) {
                body.textContent = 'Proyeksi gagal dimuat. Cek koneksimu.';
            }
        }
    };

    const schedule = (event) => {
        if (relevantField.test(event.target.name ?? '')) {
            clearTimeout(timer);
            timer = setTimeout(refresh, 300);
        }
    };

    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    refresh();
}

/**
 * Diskon produk admin: pilihan [data-discount-type] (tanpa / Rupiah / persen) + [data-discount-value],
 * menghitung harga bayar secara langsung. Rumus sama dengan App\DiscountType::discountAmount().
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
        unit.textContent = type === 'percent' ? '%' : 'Rp';
        valueInput.max = type === 'percent' ? '99' : '';
        original.hidden = discount <= 0;
        original.textContent = `Rp${price.toLocaleString('id-ID')}`;
        final.textContent = `Rp${(price - discount).toLocaleString('id-ID')}`;
    };

    [priceInput, valueInput, ...typeInputs].forEach((input) => input.addEventListener('input', update));
    typeInputs.forEach((input) => input.addEventListener('change', update));
});

/**
 * Gambar produk: pixel art kecil (maks 128 px) tetap tajam saat dibesarkan; foto/render besar dibiarkan halus.
 */
document.querySelectorAll('[data-pixel-image]').forEach((image) => {
    const apply = () => {
        if (Math.max(image.naturalWidth, image.naturalHeight) <= 128) {
            image.style.imageRendering = 'pixelated';
        }
    };

    if (image.complete) {
        apply();
    } else {
        image.addEventListener('load', apply, { once: true });
    }
});

/**
 * Slider gambar di detail produk: geser langsung (scroll-snap), tombol [data-slider-step], atau [data-slider-thumbnail].
 */
document.querySelectorAll('[data-product-slider]').forEach((slider) => {
    const track = slider.querySelector('[data-slider-track]');
    const steps = slider.querySelectorAll('[data-slider-step]');
    const thumbnails = [...slider.querySelectorAll('[data-slider-thumbnail]')];

    if (thumbnails.length === 0) {
        return;
    }

    const currentIndex = () => Math.round(track.scrollLeft / track.clientWidth);
    const goTo = (index) => {
        const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        track.scrollTo({ left: index * track.clientWidth, behavior: prefersReducedMotion ? 'auto' : 'smooth' });
    };
    const update = () => {
        const index = currentIndex();
        thumbnails.forEach((thumbnail, position) => thumbnail.setAttribute('aria-current', String(position === index)));
        steps.forEach((step) => {
            const target = index + Number(step.dataset.sliderStep);
            step.disabled = target < 0 || target >= thumbnails.length;
        });
    };

    thumbnails.forEach((thumbnail, index) => thumbnail.addEventListener('click', () => goTo(index)));
    steps.forEach((step) => step.addEventListener('click', () => goTo(currentIndex() + Number(step.dataset.sliderStep))));
    track.addEventListener('scroll', update, { passive: true });
    update();
});

/**
 * Gambar produk di admin: kumpulkan file dari beberapa kali pilih, urutkan (seret / panah), hapus.
 * Setiap perubahan menyusun ulang isi input file sesuai urutan tampil, sehingga "new:N" selalu = file ke-N.
 */
document.querySelectorAll('[data-product-images]').forEach((section) => {
    const list = section.querySelector('[data-images-list]');
    const input = section.querySelector('[data-images-input]');
    const template = section.querySelector('[data-image-template]');
    const message = section.querySelector('[data-images-message]');
    const maxImages = Number(section.dataset.maxImages);
    const files = new Map();
    let dragged = null;

    const items = () => [...list.querySelectorAll('[data-image-item]')];

    const sync = () => {
        const transfer = new DataTransfer();

        items().forEach((item, index, all) => {
            if (files.has(item)) {
                item.querySelector('[data-image-token]').value = `new:${transfer.files.length}`;
                transfer.items.add(files.get(item));
            }
            item.querySelector('[data-image-move="-1"]').disabled = index === 0;
            item.querySelector('[data-image-move="1"]').disabled = index === all.length - 1;
        });

        input.files = transfer.files;
    };

    const showMessage = (text) => {
        message.textContent = text;
        message.hidden = text === '';
    };

    input.addEventListener('change', () => {
        const room = Math.max(maxImages - items().length, 0);
        const chosen = [...input.files];

        chosen.slice(0, room).forEach((file) => {
            const item = template.content.querySelector('[data-image-item]').cloneNode(true);
            item.querySelector('img').src = URL.createObjectURL(file);
            files.set(item, file);
            list.append(item);
        });

        showMessage(chosen.length > room ? `Maksimal ${maxImages} gambar per produk. Sisanya tidak ditambahkan.` : '');
        sync();
    });

    list.addEventListener('click', (event) => {
        const item = event.target.closest('[data-image-item]');
        const moveButton = event.target.closest('[data-image-move]');

        if (moveButton) {
            if (moveButton.dataset.imageMove === '-1') {
                item.previousElementSibling?.before(item);
            } else {
                item.nextElementSibling?.after(item);
            }
            sync();
            (moveButton.disabled ? item.querySelector('[data-image-move]:not(:disabled)') : moveButton)?.focus();
        } else if (event.target.closest('[data-image-delete]')) {
            if (files.has(item)) {
                URL.revokeObjectURL(item.querySelector('img').src);
                files.delete(item);
            }
            item.remove();
            showMessage('');
            sync();
        }
    });

    list.addEventListener('dragstart', (event) => {
        dragged = event.target.closest('[data-image-item]');
        event.dataTransfer.effectAllowed = 'move';
        dragged?.classList.add('opacity-40');
    });

    list.addEventListener('dragover', (event) => {
        if (!dragged) {
            return;
        }

        event.preventDefault();
        const target = event.target.closest('[data-image-item]');

        if (target && target !== dragged) {
            const all = items();
            if (all.indexOf(dragged) < all.indexOf(target)) {
                target.after(dragged);
            } else {
                target.before(dragged);
            }
        }
    });

    list.addEventListener('drop', (event) => dragged && event.preventDefault());

    list.addEventListener('dragend', () => {
        dragged?.classList.remove('opacity-40');
        dragged = null;
        sync();
    });

    sync();
});

/**
 * Upload ikon & prefix rank: [data-image-input] menampilkan preview file terpilih di [data-image-preview];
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
 * Form gallery admin: isian batas waktu komentar hanya tampil untuk mode "Sampai tanggal".
 */
document.querySelectorAll('[data-comments-mode]').forEach((radio) => {
    const dateField = radio.form?.querySelector('[data-comments-close-date]');
    radio.addEventListener('change', () => {
        if (dateField) {
            dateField.hidden = radio.value !== 'until';
        }
    });
});

/**
 * Form gallery admin: pratinjau foto yang dipilih sebelum diupload.
 */
document.querySelectorAll('[data-gallery-upload]').forEach((field) => {
    const input = field.querySelector('[data-gallery-upload-input]');
    const preview = field.querySelector('[data-gallery-upload-preview]');
    let objectUrls = [];

    input.addEventListener('change', () => {
        objectUrls.forEach((url) => URL.revokeObjectURL(url));
        objectUrls = [...input.files].map((file) => URL.createObjectURL(file));
        preview.replaceChildren(
            ...objectUrls.map((url, index) => {
                const item = document.createElement('li');
                item.className = 'relative aspect-square overflow-hidden rounded-lg border border-white/10 bg-ink-950';
                const image = document.createElement('img');
                image.src = url;
                image.alt = '';
                image.className = 'size-full object-cover';
                const size = document.createElement('span');
                size.className = 'absolute inset-x-0 bottom-0 bg-ink-950/80 px-1.5 py-0.5 text-[10px] text-iron-200';
                size.textContent = `${(input.files[index].size / 1024 / 1024).toFixed(1)} MB`;
                item.append(image, size);
                return item;
            }),
        );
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
 * Pembayaran pesanan: buka popup QRIS Midtrans Snap. Callback hanya me-reload halaman —
 * server yang mengecek status ke Midtrans sebelum pesanan diproses.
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

/*
 * Pembayaran pesanan (QR Tripay di halaman): cek status berkala, reload saat sudah tidak menunggu.
 * Status tetap diverifikasi server ke Tripay — JS hanya memicu tampilan ulang.
 */
document.querySelectorAll('[data-payment-status-poll]').forEach((container) => {
    const url = container.dataset.paymentStatusPoll;
    const initialStatus = container.dataset.paymentStatus;
    const intervalMs = 8000;
    let timer = null;

    const check = async () => {
        if (document.hidden) {
            return;
        }

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                return;
            }

            const data = await response.json();

            if (data.status && data.status !== initialStatus) {
                window.clearInterval(timer);
                window.location.reload();
            }
        } catch {
            /* Jaringan putus sebentar: coba lagi di putaran berikutnya. */
        }
    };

    timer = window.setInterval(check, intervalMs);
    document.addEventListener('visibilitychange', check);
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
