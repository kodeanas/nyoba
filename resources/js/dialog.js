/**
 * Pop up konfirmasi & isian buatan sendiri (pengganti window.confirm / window.prompt bawaan browser).
 * Memakai elemen <dialog> native: fokus terkunci di dalam dialog, Escape = batal, klik di luar kotak = batal.
 */

const TONE_CLASSES = {
    primary: 'bg-gold-400 text-ink-950 hover:bg-gold-300',
    danger: 'bg-red-500 text-white hover:bg-red-400',
    success: 'bg-emerald-500 text-ink-950 hover:bg-emerald-400',
};

/** Ikon pemberitahuan (pop up jadi rata tengah dengan ikon di atas judul). SVG statis, sama dengan ikon "alert" situs. */
const NOTICE_ICONS = {
    warning: { classes: 'bg-gold-400/15 text-gold-300 ring-gold-400/30', svg: '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>' },
    error: { classes: 'bg-red-500/15 text-red-300 ring-red-500/30', svg: '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>' },
    success: { classes: 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/30', svg: '<path d="M20 6 9 17l-5-5"/>', tone: 'success', border: 'border-emerald-500/30' },
};

/** Posisi tombol pop up terkunci (kiri / tengah / kanan). Selalu beda dari posisi sebelumnya supaya tidak bisa ditebak. */
const LOCKED_BUTTON_POSITIONS = ['justify-start', 'justify-center', 'justify-end'];
let lastLockedButtonPosition = null;

function nextLockedButtonPosition() {
    const choices = LOCKED_BUTTON_POSITIONS.filter((position) => position !== lastLockedButtonPosition);
    lastLockedButtonPosition = choices[Math.floor(Math.random() * choices.length)];

    return lastLockedButtonPosition;
}

/**
 * Baris rincian (opsional) tampil sebagai tabel label–nilai di bawah pesan, mis. rincian pembelian.
 * style: 'strong' (nilai tebal/putih), 'strike' (dicoret), 'positive' / 'negative' (hijau / merah). divider: garis pemisah di atas baris.
 *
 * @typedef {{ label: string, value: string, style?: 'strong'|'strike'|'positive'|'negative', divider?: boolean }} DialogDetail
 *
 * locked: hanya bisa ditutup lewat tombolnya (klik di luar & Escape diabaikan), dan tombol itu ditaruh acak di kiri / kanan
 * supaya tidak bisa diklik otomatis di posisi yang sama (penghambat bot spam komentar).
 *
 * @param {{ message: string, title?: string, details?: DialogDetail[], note?: string, confirmLabel?: string, cancelLabel?: string|null, tone?: keyof TONE_CLASSES, icon?: keyof NOTICE_ICONS, input?: { value?: string, placeholder?: string, readOnly?: boolean }, locked?: boolean }} options
 * @returns {Promise<{ confirmed: boolean, value: string|null }>}
 */
function openDialog({ message, title, details = [], note, confirmLabel = 'OK', cancelLabel = 'Batal', tone = 'primary', icon, input, locked = false }) {
    return new Promise((resolve) => {
        const dialog = document.createElement('dialog');
        dialog.className =
            `app-dialog m-auto w-[calc(100%-2rem)] ${details.length ? 'max-w-md' : 'max-w-sm'} rounded-2xl border ${NOTICE_ICONS[icon]?.border ?? 'border-white/10'} bg-ink-900 p-0 text-iron-200 shadow-2xl shadow-black/60 backdrop:bg-ink-950/75 backdrop:backdrop-blur-sm`;

        const form = document.createElement('form');
        form.method = 'dialog';
        const notice = NOTICE_ICONS[icon];
        form.className = notice ? 'p-6 text-center' : 'p-5 sm:p-6';

        if (notice) {
            const badge = document.createElement('span');
            badge.className = `mx-auto mb-4 grid size-14 place-items-center rounded-full ring-4 ${notice.classes}`;
            badge.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-7" aria-hidden="true">${notice.svg}</svg>`;
            form.append(badge);
        }

        if (title) {
            const heading = document.createElement('h2');
            heading.className = 'font-display text-xl text-white';
            heading.textContent = title;
            form.append(heading);
        }

        const text = document.createElement('p');
        text.className = title ? `mt-2 text-iron-300 ${notice ? 'text-base' : 'text-sm'}` : 'text-base text-white';
        text.textContent = message;
        form.append(text);

        if (details.length) {
            const list = document.createElement('dl');
            list.className = 'mt-4 rounded-xl bg-ink-950/70 px-4 py-1 text-sm ring-1 ring-white/5';

            details.forEach((detail) => {
                const row = document.createElement('div');
                row.className = `flex items-start justify-between gap-4 py-2 ${detail.divider ? 'mt-1 border-t border-white/8 pt-3' : ''}`;

                const label = document.createElement('dt');
                label.className = 'shrink-0 text-iron-400';
                label.textContent = detail.label;

                const value = document.createElement('dd');
                value.className = `min-w-0 text-right break-words ${
                    {
                        strong: 'font-bold text-white',
                        strike: 'text-iron-500 line-through',
                        positive: 'font-semibold text-emerald-400',
                        negative: 'font-semibold text-red-300',
                    }[detail.style] ?? 'text-iron-100'
                }`;
                value.textContent = detail.value;

                row.append(label, value);
                list.append(row);
            });

            form.append(list);
        }

        if (note) {
            const noteText = document.createElement('p');
            noteText.className = 'mt-3 text-xs leading-relaxed text-iron-400';
            noteText.textContent = note;
            form.append(noteText);
        }

        let field = null;
        if (input) {
            field = document.createElement('input');
            field.type = 'text';
            field.value = input.value ?? '';
            field.placeholder = input.placeholder ?? '';
            field.readOnly = Boolean(input.readOnly);
            field.className =
                'mt-4 w-full rounded-lg border border-white/10 bg-ink-950 px-3 py-2.5 font-mono text-sm text-white focus:border-gold-400 focus:outline-none';
            form.append(field);
        }

        const actions = document.createElement('div');
        actions.className = locked
            ? `mt-6 flex ${nextLockedButtonPosition()}`
            : notice
              ? 'mt-6 flex'
              : 'mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end';

        if (cancelLabel) {
            const cancelButton = document.createElement('button');
            cancelButton.type = 'submit';
            cancelButton.value = 'cancel';
            cancelButton.className = 'rounded-lg px-4 py-2.5 text-sm font-semibold text-iron-300 transition hover:bg-white/5 hover:text-white';
            cancelButton.textContent = cancelLabel;
            actions.append(cancelButton);
        }

        const confirmButton = document.createElement('button');
        confirmButton.type = 'submit';
        confirmButton.value = 'confirm';
        confirmButton.className = `rounded-lg px-4 py-2.5 text-sm font-bold transition ${locked ? 'min-w-28' : notice ? 'w-full' : ''} ${TONE_CLASSES[tone] ?? TONE_CLASSES.primary}`;
        confirmButton.textContent = confirmLabel;
        actions.append(confirmButton);

        form.append(actions);
        dialog.append(form);

        dialog.addEventListener('click', (event) => {
            if (!locked && event.target === dialog) {
                dialog.close('cancel');
            }
        });
        dialog.addEventListener('cancel', (event) => {
            if (locked) {
                event.preventDefault();
            }
        });

        dialog.addEventListener('close', () => {
            const confirmed = dialog.returnValue === 'confirm';
            dialog.remove();
            resolve({ confirmed, value: confirmed && field ? field.value : null });
        });

        document.body.append(dialog);
        dialog.showModal();

        if (field) {
            field.focus();
            field.select();
        } else if (locked) {
            dialog.tabIndex = -1;
            dialog.classList.add('outline-none');
            dialog.focus();
        } else {
            confirmButton.focus();
        }
    });
}

/**
 * @param {string} message
 * @param {{ title?: string, details?: DialogDetail[], note?: string, confirmLabel?: string, cancelLabel?: string, tone?: 'primary'|'danger'|'success' }} [options]
 * @returns {Promise<boolean>}
 */
export async function confirmDialog(message, options = {}) {
    const { confirmed } = await openDialog({ message, ...options });

    return confirmed;
}

/**
 * @param {string} message
 * @param {{ value?: string, placeholder?: string, title?: string, confirmLabel?: string }} [options]
 * @returns {Promise<string|null>} null bila dibatalkan
 */
export async function promptDialog(message, { value, placeholder, ...options } = {}) {
    const { value: answer } = await openDialog({ message, input: { value, placeholder }, ...options });

    return answer;
}

/**
 * Pemberitahuan satu tombol (pengganti window.alert), mis. isian yang belum benar.
 *
 * @param {string} message
 * @param {{ title?: string, confirmLabel?: string, icon?: 'warning'|'error'|'success' }} [options]
 * @returns {Promise<void>}
 */
export async function alertDialog(message, options = {}) {
    const icon = options.icon ?? 'warning';

    await openDialog({
        message,
        confirmLabel: icon === 'success' ? 'Oke, mantap' : 'Mengerti',
        cancelLabel: null,
        tone: NOTICE_ICONS[icon]?.tone ?? 'primary',
        ...options,
        icon,
    });
}

/**
 * Pemberitahuan yang hanya bisa ditutup lewat tombolnya (posisi tombol acak kiri / kanan), mis. setelah kirim komentar.
 *
 * @param {string} message
 * @param {{ title?: string, confirmLabel?: string, icon?: 'warning'|'error'|'success' }} [options]
 * @returns {Promise<void>}
 */
export async function lockedAlertDialog(message, options = {}) {
    await alertDialog(message, { confirmLabel: 'Tutup', ...options, locked: true });
}

/**
 * Menampilkan teks yang siap disalin manual (dipakai bila clipboard tidak tersedia).
 *
 * @param {string} message
 * @param {string} text
 */
export function showCopyDialog(message, text) {
    return openDialog({ message, input: { value: text, readOnly: true }, confirmLabel: 'Tutup', cancelLabel: null });
}
