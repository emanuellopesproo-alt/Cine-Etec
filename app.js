const initConfirmForms = (root = document) => {
    root.querySelectorAll('[data-confirm]').forEach((form) => {
        if (form.dataset.confirmBound === '1') {
            return;
        }

        form.dataset.confirmBound = '1';
        form.addEventListener('submit', (event) => {
            const isAdminPost = window.location.pathname.includes('/admin/index.php')
                && form.method.toLowerCase() === 'post';

            if (isAdminPost) {
                return;
            }

            const message = form.getAttribute('data-confirm') || 'Confirmar esta acao?';

            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
};

const initCopyButtons = (root = document) => {
    root.querySelectorAll('[data-copy-target]').forEach((button) => {
        if (button.dataset.copyBound === '1') {
            return;
        }

        button.dataset.copyBound = '1';
        button.addEventListener('click', async () => {
            const target = document.querySelector(button.getAttribute('data-copy-target'));

            if (!target) {
                return;
            }

            const text = (target.value || target.textContent || '').trim();

            try {
                await navigator.clipboard.writeText(text);
                const original = button.textContent;
                button.textContent = 'Copiado';
                window.setTimeout(() => {
                    button.textContent = original;
                }, 1400);
            } catch (error) {
                window.prompt('Copie o Pix:', text);
            }
        });
    });
};

const initCheckoutForms = (root = document) => {
    root.querySelectorAll('[data-checkout-form]').forEach((form) => {
        if (form.dataset.checkoutBound === '1') {
            return;
        }

        form.dataset.checkoutBound = '1';
        const selectedCount = form.querySelector('[data-selected-count]');
        const total = form.querySelector('[data-total]');
        const pixBox = form.querySelector('[data-pix-box]');
        const pixCode = form.querySelector('[data-pix-code]');
        const qrCode = form.querySelector('[data-qr-code]');
        const price = Number.parseFloat(total?.dataset.price || '0');
        const formatter = new Intl.NumberFormat('pt-BR', {
            style: 'currency',
            currency: 'BRL',
        });

        const emv = (id, value) => `${id}${String(value.length).padStart(2, '0')}${value}`;
        const ascii = (value, limit) => value
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toUpperCase()
            .replace(/[^A-Z0-9 ]/g, '')
            .replace(/\s+/g, ' ')
            .trim()
            .slice(0, limit);
        const crc16 = (payload) => {
            let crc = 0xffff;

            for (let offset = 0; offset < payload.length; offset += 1) {
                crc ^= payload.charCodeAt(offset) << 8;

                for (let bit = 0; bit < 8; bit += 1) {
                    crc = (crc & 0x8000) ? ((crc << 1) ^ 0x1021) : (crc << 1);
                    crc &= 0xffff;
                }
            }

            return crc.toString(16).toUpperCase().padStart(4, '0');
        };
        const pixPayload = (amount) => {
            if (!pixBox) {
                return '';
            }

            const pixKey = pixBox.dataset.pixKey || '';
            const merchant = ascii(pixBox.dataset.pixMerchant || 'CineEtec', 25) || 'CINEETEC';
            const txid = ascii(pixBox.dataset.pixTxid || 'CINEETEC', 25) || 'CINEETEC';
            const account = emv('00', 'BR.GOV.BCB.PIX') + emv('01', pixKey);
            let payload = emv('00', '01')
                + emv('26', account)
                + emv('52', '0000')
                + emv('53', '986');

            if (amount > 0) {
                payload += emv('54', amount.toFixed(2));
            }

            payload += emv('58', 'BR')
                + emv('59', merchant)
                + emv('60', 'SAO PAULO')
                + emv('62', emv('05', txid))
                + '6304';

            return payload + crc16(payload);
        };

        const refresh = () => {
            const checked = form.querySelectorAll('input[name="assentos[]"]:checked').length;
            const amount = price * checked;

            if (selectedCount) {
                selectedCount.textContent = String(checked);
            }

            if (total) {
                total.textContent = formatter.format(amount);
            }

            if (pixCode && qrCode) {
                const payload = pixPayload(amount);
                pixCode.value = payload;
                qrCode.src = `https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=12&data=${encodeURIComponent(payload)}`;
            }
        };

        form.querySelectorAll('input[name="assentos[]"]').forEach((input) => {
            input.addEventListener('change', refresh);
        });

        refresh();
    });
};

// ── Admin Seat Map Interaction ──
const initAdminSeatMap = (root = document) => {
    const seatMap = root.getElementById('seat-map');
    if (!seatMap) {
        return;
    }

    const selectedAssentos = new Set();
    const selectedInput = root.getElementById('selected-assentos');
    const selectedCountSpan = root.getElementById('selected-count');
    const clearBtn = root.getElementById('btn-clear-selection');
    const blockBtn = root.getElementById('btn-block');
    const blockForm = root.getElementById('block-form');
    const sessaoId = seatMap.dataset.sessaoId;

    // Click to select/deselect free seats
    seatMap.querySelectorAll('.seat-free').forEach((seat) => {
        if (seat.dataset.seatBound === '1') {
            return;
        }
        seat.dataset.seatBound = '1';

        seat.addEventListener('click', () => {
            const num = seat.dataset.assento;

            if (selectedAssentos.has(num)) {
                selectedAssentos.delete(num);
                seat.classList.remove('seat-selected');
            } else {
                selectedAssentos.add(num);
                seat.classList.add('seat-selected');
            }

            updateSelection();
        });
    });

    const updateSelection = () => {
        const sorted = Array.from(selectedAssentos).sort((a, b) => Number(a) - Number(b));
        selectedInput.value = sorted.join(',');
        selectedCountSpan.textContent = sorted.length;
        if (blockBtn) blockBtn.disabled = sorted.length === 0;
    };

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            selectedAssentos.clear();
            seatMap.querySelectorAll('.seat-selected').forEach((s) => {
                s.classList.remove('seat-selected');
            });
            updateSelection();
        });
    }

    if (blockBtn && blockForm) {
        blockBtn.addEventListener('click', () => {
            // Remove existing assentos[] inputs first
            blockForm.querySelectorAll('input[name="assentos[]"]').forEach((input) => {
                input.remove();
            });

            const hiddenInput = root.getElementById('selected-assentos');
            if (!hiddenInput) {
                window.alert('Erro interno: campo oculto não encontrado.');
                return;
            }

            const values = hiddenInput.value.split(',').filter(Boolean);

            if (values.length === 0) {
                window.alert('Selecione pelo menos um assento livre no mapa.');
                return;
            }

            // Add individual hidden inputs for each selected seat
            values.forEach((val) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'assentos[]';
                input.value = val.trim();
                blockForm.appendChild(input);
            });

            // Submit the form natively
            blockForm.submit();
        });
    }
};

const initPage = (root = document) => {
    initAdminSeatMap(root);
    initConfirmForms(root);
    initCopyButtons(root);
    initCheckoutForms(root);
};

initPage();
