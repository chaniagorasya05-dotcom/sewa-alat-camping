(function () {
    'use strict';

    const basePath = window.APP_BASE_PATH || '';
    const state = {
        csrfToken: '',
        employee: null,
        equipment: [],
        availability: [],
        draftItems: {},
        availabilityRequestId: 0,
        toastTimer: null
    };

    const titles = {
        rentals: 'Penyewaan',
        returns: 'Pengembalian',
        equipment: 'Inventaris',
        history: 'Riwayat penyewa',
        ai: 'Rekomendasi AI'
    };

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[character];
        });
    }

    function localDate(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return year + '-' + month + '-' + day;
    }

    function setDefaultDates() {
        const today = localDate(new Date());
        const tomorrow = localDate(new Date(new Date().setDate(new Date().getDate() + 1)));
        const rentalStart = document.getElementById('rental-start');
        const rentalDue = document.getElementById('rental-due');
        const aiStart = document.getElementById('ai-start');
        const aiDue = document.getElementById('ai-due');
        [rentalStart, rentalDue, aiStart, aiDue].forEach(function (input) {
            input.min = today;
        });
        rentalStart.value = today;
        rentalDue.value = tomorrow;
        aiStart.value = today;
        aiDue.value = tomorrow;
        document.getElementById('today-label').textContent = new Intl.DateTimeFormat('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        }).format(new Date()).toUpperCase();
    }

    function showToast(message, isError) {
        const toast = document.getElementById('toast');
        toast.textContent = message;
        toast.classList.toggle('error', Boolean(isError));
        toast.classList.add('visible');
        window.clearTimeout(state.toastTimer);
        state.toastTimer = window.setTimeout(function () {
            toast.classList.remove('visible');
        }, 4200);
    }

    function apiError(message, code, status) {
        this.name = 'ApiError';
        this.message = message;
        this.code = code;
        this.status = status;
    }
    apiError.prototype = Object.create(Error.prototype);

    async function request(path, options) {
        const config = Object.assign({ method: 'GET' }, options || {});
        const headers = Object.assign({ Accept: 'application/json' }, config.headers || {});
        if (config.body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }
        if (['POST', 'PUT', 'PATCH', 'DELETE'].indexOf(config.method.toUpperCase()) !== -1 && state.csrfToken) {
            headers['X-CSRF-Token'] = state.csrfToken;
        }
        const response = await fetch(basePath + '/api/' + path, {
            method: config.method,
            credentials: 'same-origin',
            headers: headers,
            body: config.body === undefined ? undefined : JSON.stringify(config.body)
        });
        let payload;
        try {
            payload = await response.json();
        } catch (error) {
            throw new apiError('Server mengirim respons yang tidak dapat dibaca.', 'INVALID_RESPONSE', response.status);
        }
        if (!response.ok || !payload.success) {
            const details = payload && payload.error ? payload.error : {};
            throw new apiError(details.message || 'Permintaan gagal.', details.code || 'REQUEST_FAILED', response.status);
        }
        return payload.data;
    }

    function setLoginError(message) {
        const target = document.getElementById('login-error');
        target.textContent = message || '';
        target.classList.toggle('visible', Boolean(message));
    }

    function showLogin() {
        state.employee = null;
        document.getElementById('login-overlay').classList.remove('hidden');
        document.getElementById('staff-name').textContent = 'Belum login';
    }

    async function initialize() {
        setDefaultDates();
        try {
            const csrf = await request('auth/csrf');
            state.csrfToken = csrf.csrf_token;
            const session = await request('auth/me');
            state.csrfToken = session.csrf_token;
            enterApplication(session.employee);
        } catch (error) {
            showLogin();
            if (error.status && error.status !== 401) {
                setLoginError(error.message);
            }
        }
    }

    function enterApplication(employee) {
        state.employee = employee;
        state.csrfToken = state.csrfToken || '';
        document.getElementById('staff-name').textContent = employee.full_name;
        document.getElementById('login-overlay').classList.add('hidden');
        setLoginError('');
        showView('rentals');
        loadAvailability();
    }

    async function submitLogin(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = form.querySelector('button[type="submit"]');
        const values = new FormData(form);
        button.disabled = true;
        setLoginError('');
        try {
            if (!state.csrfToken) {
                const csrf = await request('auth/csrf');
                state.csrfToken = csrf.csrf_token;
            }
            const result = await request('auth/login', {
                method: 'POST',
                body: {
                    username: values.get('username'),
                    password: values.get('password')
                }
            });
            state.csrfToken = result.csrf_token;
            form.reset();
            enterApplication(result.employee);
        } catch (error) {
            setLoginError(error.message);
        } finally {
            button.disabled = false;
        }
    }

    async function logout() {
        try {
            await request('auth/logout', { method: 'POST', body: {} });
            state.csrfToken = '';
            const csrf = await request('auth/csrf');
            state.csrfToken = csrf.csrf_token;
            showLogin();
        } catch (error) {
            showToast(error.message, true);
        }
    }

    function showView(view) {
        if (!titles[view]) {
            return;
        }
        document.querySelectorAll('.view-panel').forEach(function (panel) {
            panel.classList.toggle('hidden', panel.id !== 'view-' + view);
        });
        document.querySelectorAll('.nav-link').forEach(function (link) {
            link.classList.toggle('active', link.dataset.view === view);
        });
        document.getElementById('page-title').textContent = titles[view];
        document.getElementById('sidebar').classList.remove('open');
        if (view === 'equipment') {
            loadEquipment();
        } else if (view === 'returns') {
            loadReturns();
        }
        state.currentView = view;
    }

    function selectedPeriod() {
        return {
            startDate: document.getElementById('rental-start').value,
            dueDate: document.getElementById('rental-due').value
        };
    }

    async function loadAvailability() {
        const list = document.getElementById('availability-list');
        const period = selectedPeriod();
        const requestId = ++state.availabilityRequestId;
        if (!period.startDate || !period.dueDate || period.dueDate < period.startDate) {
            list.innerHTML = '<div class="empty-state compact">Tanggal pengembalian harus sama atau setelah tanggal sewa.</div>';
            state.availability = [];
            return;
        }
        list.innerHTML = '<div class="empty-state compact">Memeriksa stok untuk tanggal yang dipilih…</div>';
        try {
            const params = new URLSearchParams({
                start_date: period.startDate,
                due_date: period.dueDate
            });
            const result = await request('availability?' + params.toString());
            if (requestId !== state.availabilityRequestId) {
                return;
            }
            state.availability = result.items;
            renderAvailability();
        } catch (error) {
            if (requestId === state.availabilityRequestId) {
                list.innerHTML = '<div class="empty-state compact">' + escapeHtml(error.message) + '</div>';
            }
        }
    }

    function renderAvailability() {
        const list = document.getElementById('availability-list');
        if (!state.availability.length) {
            list.innerHTML = '<div class="empty-state compact">Inventaris belum berisi peralatan. Tambahkan barang dan stok aktual terlebih dahulu.<br><button class="text-button" type="button" data-open-inventory>Kelola inventaris →</button></div>';
            return;
        }
        list.innerHTML = state.availability.map(function (item) {
            const quantity = Math.min(Number(state.draftItems[item.id] || 0), item.available);
            state.draftItems[item.id] = quantity;
            const capacity = item.capacity ? ' · ' + escapeHtml(item.capacity) : '';
            const isAvailable = item.available > 0;
            return '<div class="availability-item">' +
                '<div><div class="availability-name">' + escapeHtml(item.name) + '</div>' +
                '<div class="availability-meta">' + escapeHtml(item.type) + capacity + ' · stok total ' + item.stock + '</div></div>' +
                '<span class="stock-pill ' + (isAvailable ? '' : 'none') + '">' +
                (isAvailable ? item.available + ' tersedia' : 'Tidak tersedia') + '</span>' +
                '<input type="number" min="0" max="' + item.available + '" step="1" value="' + quantity + '" data-equipment-quantity="' + item.id + '" aria-label="Jumlah ' + escapeHtml(item.name) + '"' +
                (isAvailable ? '' : ' disabled') + '></div>';
        }).join('');
    }

    async function submitRental(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const values = new FormData(form);
        const items = state.availability.map(function (item) {
            return {
                equipment_id: item.id,
                quantity: Number(state.draftItems[item.id] || 0)
            };
        }).filter(function (item) {
            return item.quantity > 0;
        });
        if (!items.length) {
            showToast('Pilih setidaknya satu peralatan untuk disewakan.', true);
            return;
        }
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const result = await request('rentals', {
                method: 'POST',
                body: {
                    renter_name: values.get('renter_name'),
                    phone: values.get('phone'),
                    start_date: values.get('start_date'),
                    due_date: values.get('due_date'),
                    items: items
                }
            });
            showToast('Penyewaan #' + result.rental.id + ' berhasil disimpan.');
            form.elements.renter_name.value = '';
            form.elements.phone.value = '';
            state.draftItems = {};
            await loadAvailability();
            if (state.currentView === 'returns') {
                await loadReturns();
            }
        } catch (error) {
            showToast(error.message, true);
            if (error.code === 'INSUFFICIENT_STOCK') {
                loadAvailability();
            }
        } finally {
            button.disabled = false;
        }
    }

    async function loadEquipment() {
        const rows = document.getElementById('equipment-rows');
        rows.innerHTML = '<tr><td colspan="5" class="empty-state">Memuat inventaris…</td></tr>';
        try {
            const result = await request('equipment');
            state.equipment = result.items;
            document.getElementById('equipment-count').textContent = result.items.length + ' jenis peralatan';
            renderEquipment();
        } catch (error) {
            rows.innerHTML = '<tr><td colspan="5" class="empty-state">' + escapeHtml(error.message) + '</td></tr>';
        }
    }

    function renderEquipment() {
        const rows = document.getElementById('equipment-rows');
        if (!state.equipment.length) {
            rows.innerHTML = '<tr><td colspan="5" class="empty-state">Belum ada peralatan. Tambahkan inventaris menggunakan formulir di samping.</td></tr>';
            return;
        }
        rows.innerHTML = state.equipment.map(function (item) {
            return '<tr><td><span class="table-primary">' + escapeHtml(item.name) + '</span><span class="table-muted">ID #' + item.id + '</span></td>' +
                '<td>' + escapeHtml(item.type) + '</td><td>' + escapeHtml(item.capacity || '—') + '</td>' +
                '<td><span class="stock-pill">' + item.stock + ' unit</span></td>' +
                '<td><div class="row-actions"><button class="icon-button" type="button" data-edit-equipment="' + item.id + '">Ubah</button>' +
                '<button class="icon-button danger" type="button" data-delete-equipment="' + item.id + '">Hapus</button></div></td></tr>';
        }).join('');
    }

    function resetEquipmentForm() {
        const form = document.getElementById('equipment-form');
        form.reset();
        form.elements.id.value = '';
        form.elements.stock.value = '0';
        document.getElementById('equipment-form-title').textContent = 'Tambah peralatan';
    }

    function editEquipment(id) {
        const item = state.equipment.find(function (equipment) {
            return equipment.id === id;
        });
        if (!item) {
            return;
        }
        const form = document.getElementById('equipment-form');
        form.elements.id.value = String(item.id);
        form.elements.name.value = item.name;
        form.elements.type.value = item.type;
        form.elements.capacity.value = item.capacity || '';
        form.elements.stock.value = String(item.stock);
        document.getElementById('equipment-form-title').textContent = 'Ubah peralatan';
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        form.elements.name.focus();
    }

    async function saveEquipment(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const values = new FormData(form);
        const id = values.get('id');
        const body = {
            name: values.get('name'),
            type: values.get('type'),
            capacity: values.get('capacity'),
            stock: Number(values.get('stock'))
        };
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            if (id) {
                await request('equipment/' + encodeURIComponent(id), { method: 'PUT', body: body });
                showToast('Peralatan berhasil diperbarui.');
            } else {
                await request('equipment', { method: 'POST', body: body });
                showToast('Peralatan berhasil ditambahkan.');
            }
            resetEquipmentForm();
            await loadEquipment();
            await loadAvailability();
        } catch (error) {
            showToast(error.message, true);
        } finally {
            button.disabled = false;
        }
    }

    async function deleteEquipment(id) {
        const item = state.equipment.find(function (equipment) {
            return equipment.id === id;
        });
        if (!item || !window.confirm('Hapus "' + item.name + '" dari inventaris? Peralatan dengan riwayat penyewaan tidak dapat dihapus.')) {
            return;
        }
        try {
            await request('equipment/' + encodeURIComponent(id), { method: 'DELETE' });
            showToast('Peralatan berhasil dihapus.');
            await loadEquipment();
            await loadAvailability();
        } catch (error) {
            showToast(error.message, true);
        }
    }

    function statusLabel(status) {
        const labels = {
            ordered: 'Dipesan',
            taken: 'Diambil',
            returned: 'Dikembalikan',
            cancelled: 'Dibatalkan'
        };
        return labels[status] || status;
    }

    function rentalCard(rental, showActions) {
        const itemText = rental.items.map(function (item) {
            return escapeHtml(item.name) + ' × ' + item.quantity;
        }).join(' · ');
        const lateBadge = rental.overdue
            ? '<span class="status-badge status-overdue">Terlambat</span>'
            : (Number(rental.late_days) > 0
                ? '<span class="status-badge status-overdue">Terlambat ' + Number(rental.late_days) + ' hari</span>'
                : '');
        let actions = '';
        if (showActions && rental.status === 'ordered') {
            actions = '<div class="rental-card-actions"><button class="button button-primary button-small" type="button" data-rental-status="taken" data-rental-id="' + rental.id + '">Tandai diambil</button>' +
                '<button class="button button-quiet button-small" type="button" data-rental-status="cancelled" data-rental-id="' + rental.id + '">Batalkan</button></div>';
        } else if (showActions && rental.status === 'taken') {
            actions = '<div class="rental-card-actions"><button class="button button-primary button-small" type="button" data-rental-status="returned" data-rental-id="' + rental.id + '">Tandai dikembalikan</button></div>';
        }
        return '<article class="rental-card ' + (rental.overdue ? 'overdue-card' : '') + '">' +
            '<div class="rental-card-top"><div><h4>Penyewaan #' + rental.id + ' · ' + escapeHtml(rental.renter_name) + '</h4>' +
            '<p>' + escapeHtml(rental.renter_phone) + '<br>' + escapeHtml(rental.start_date) + ' — ' + escapeHtml(rental.due_date) + '</p></div>' +
            '<div><span class="status-badge status-' + escapeHtml(rental.status) + '">' + escapeHtml(statusLabel(rental.status)) + '</span>' + lateBadge + '</div></div>' +
            '<p class="rental-items-line">' + (itemText || 'Tidak ada item') + '</p>' + actions + '</article>';
    }

    async function loadReturns() {
        const target = document.getElementById('return-list');
        target.innerHTML = '<div class="empty-state">Memuat daftar pengembalian…</div>';
        try {
            const result = await request('rentals/returns');
            target.innerHTML = result.items.length
                ? result.items.map(function (rental) { return rentalCard(rental, true); }).join('')
                : '<div class="empty-state">Tidak ada penyewaan yang menunggu pengembalian.</div>';
        } catch (error) {
            target.innerHTML = '<div class="empty-state">' + escapeHtml(error.message) + '</div>';
        }
    }

    async function changeRentalStatus(id, status) {
        const messages = {
            taken: 'Tandai penyewaan #' + id + ' sebagai sudah diambil?',
            returned: 'Konfirmasi bahwa peralatan pada penyewaan #' + id + ' sudah dikembalikan?',
            cancelled: 'Batalkan penyewaan #' + id + '? Riwayatnya tetap tersimpan.'
        };
        if (!window.confirm(messages[status])) {
            return;
        }
        try {
            await request('rentals/' + encodeURIComponent(id) + '/status', {
                method: 'PATCH',
                body: { status: status }
            });
            showToast(status === 'cancelled' ? 'Penyewaan dibatalkan; riwayat tetap tersimpan.' : 'Status penyewaan berhasil diperbarui.');
            await loadReturns();
            await loadAvailability();
        } catch (error) {
            showToast(error.message, true);
        }
    }

    async function searchHistory(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const phone = new FormData(form).get('phone');
        const target = document.getElementById('history-results');
        target.innerHTML = '<div class="empty-state">Mencari riwayat…</div>';
        try {
            const result = await request('renters/history?phone=' + encodeURIComponent(phone));
            if (!result.renter) {
                target.innerHTML = '<div class="panel-card history-empty"><div class="empty-state">Tidak ditemukan penyewa dengan nomor telepon tersebut.</div></div>';
                return;
            }
            const rentals = result.rentals;
            const heading = '<div class="history-person"><div class="avatar">P</div><div><strong>' +
                escapeHtml(result.renter.full_name) + '</strong><p>' + escapeHtml(result.renter.phone) + '</p></div>' +
                '<span class="history-count">' + rentals.length + ' penyewaan</span></div>';
            if (!rentals.length) {
                target.innerHTML = heading + '<div class="panel-card"><div class="empty-state">Belum ada riwayat penyewaan.</div></div>';
                return;
            }
            const cards = rentals.map(function (rental) {
                return rentalCard(rental, false);
            }).join('');
            target.innerHTML = heading + '<div class="return-list">' + cards + '</div>';
        } catch (error) {
            target.innerHTML = '<div class="panel-card"><div class="empty-state">' + escapeHtml(error.message) + '</div></div>';
        }
    }

    async function requestRecommendations(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = document.getElementById('ai-submit');
        const values = new FormData(form);
        const target = document.getElementById('ai-results');
        button.disabled = true;
        button.textContent = 'Meminta rekomendasi…';
        target.innerHTML = '<div class="panel-card ai-recommendation"><div class="empty-state">Memeriksa stok lalu menghubungi OmniRoute…</div></div>';
        try {
            const result = await request('ai/recommendations', {
                method: 'POST',
                body: {
                    story: values.get('story'),
                    start_date: values.get('start_date'),
                    due_date: values.get('due_date')
                }
            });
            renderRecommendations(result);
        } catch (error) {
            if (error.code === 'NO_EQUIPMENT_AVAILABLE') {
                target.innerHTML = '<div class="panel-card ai-recommendation"><div class="panel-heading"><div><h3>Belum ada barang dengan stok tersedia</h3>' +
                    '<p>' + escapeHtml(error.message) + ' Pastikan inventaris sudah diisi dengan stok aktual atau pilih rentang tanggal lain.</p></div></div>' +
                    '<button class="text-button" type="button" data-open-inventory>Periksa inventaris →</button></div>';
            } else {
                target.innerHTML = '<div class="panel-card ai-recommendation"><div class="panel-heading"><div><h3>Rekomendasi belum tersedia</h3>' +
                    '<p>' + escapeHtml(error.message) + '</p></div></div><button class="text-button" type="button" data-open-rentals>Pilih peralatan secara manual →</button></div>';
            }
        } finally {
            button.disabled = false;
            button.innerHTML = '<span>✦</span> Buat rekomendasi';
        }
    }

    function renderRecommendations(result) {
        const target = document.getElementById('ai-results');
        if (!result.items.length) {
            target.innerHTML = '<div class="panel-card ai-recommendation"><div class="empty-state">AI tidak memilih peralatan untuk kebutuhan ini. Anda dapat memilih peralatan manual.</div></div>';
            return;
        }
        const rows = result.items.map(function (item) {
            return '<div class="ai-result-item"><div><div class="availability-name">' + escapeHtml(item.name) + '</div>' +
                '<div class="availability-meta">' + escapeHtml(item.type) + (item.capacity ? ' · ' + escapeHtml(item.capacity) : '') + '</div>' +
                '<div class="ai-reason">' + escapeHtml(item.reason) + '</div></div>' +
                '<span class="stock-pill">' + item.available + ' tersedia</span>' +
                '<input type="number" min="0" max="' + item.available + '" value="' + item.quantity + '" step="1" data-ai-quantity="' + item.equipment_id + '" aria-label="Jumlah ' + escapeHtml(item.name) + '"></div>';
        }).join('');
        target.innerHTML = '<div class="panel-card ai-recommendation"><div class="panel-heading"><div><span class="eyebrow">DRAF YANG DAPAT DIEDIT</span>' +
            '<h3>Rekomendasi peralatan</h3><p>' + escapeHtml(result.start_date) + ' — ' + escapeHtml(result.due_date) + ' · Periksa jumlah sebelum digunakan.</p></div></div>' +
            '<div>' + rows + '</div><div class="form-footer"><span class="subtle-copy">Rekomendasi belum disimpan sebagai penyewaan.</span>' +
            '<button class="button button-primary" type="button" id="use-recommendations">Gunakan pilihan <span>→</span></button></div></div>';
    }

    function useRecommendations() {
        const values = {};
        document.querySelectorAll('[data-ai-quantity]').forEach(function (input) {
            const quantity = Number(input.value);
            if (Number.isInteger(quantity) && quantity > 0) {
                values[input.dataset.aiQuantity] = quantity;
            }
        });
        if (!Object.keys(values).length) {
            showToast('Masukkan jumlah setidaknya satu peralatan.', true);
            return;
        }
        state.draftItems = values;
        document.getElementById('rental-start').value = document.getElementById('ai-start').value;
        document.getElementById('rental-due').value = document.getElementById('ai-due').value;
        showView('rentals');
        loadAvailability();
        showToast('Draf dipindahkan ke penyewaan. Lengkapi data penyewa sebelum menyimpan.');
    }

    document.getElementById('login-form').addEventListener('submit', submitLogin);
    document.getElementById('fill-demo-employee').addEventListener('click', function () {
        const form = document.getElementById('login-form');
        form.elements.username.value = 'pegawai';
        form.elements.password.focus();
        setLoginError('');
    });
    document.getElementById('logout-button').addEventListener('click', logout);
    document.getElementById('rental-form').addEventListener('submit', submitRental);
    document.getElementById('equipment-form').addEventListener('submit', saveEquipment);
    document.getElementById('history-form').addEventListener('submit', searchHistory);
    document.getElementById('ai-form').addEventListener('submit', requestRecommendations);
    document.getElementById('equipment-reset').addEventListener('click', resetEquipmentForm);
    document.getElementById('refresh-equipment').addEventListener('click', loadEquipment);
    document.getElementById('refresh-returns').addEventListener('click', loadReturns);
    document.getElementById('mobile-menu').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('open');
    });

    document.querySelectorAll('.nav-link').forEach(function (button) {
        button.addEventListener('click', function () {
            showView(button.dataset.view);
        });
    });
    ['rental-start', 'rental-due'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', loadAvailability);
    });
    document.getElementById('availability-list').addEventListener('input', function (event) {
        const input = event.target.closest('[data-equipment-quantity]');
        if (!input) {
            return;
        }
        state.draftItems[input.dataset.equipmentQuantity] = Math.max(0, Number(input.value) || 0);
    });
    document.getElementById('equipment-rows').addEventListener('click', function (event) {
        const editButton = event.target.closest('[data-edit-equipment]');
        const deleteButton = event.target.closest('[data-delete-equipment]');
        if (editButton) {
            editEquipment(Number(editButton.dataset.editEquipment));
        } else if (deleteButton) {
            deleteEquipment(Number(deleteButton.dataset.deleteEquipment));
        }
    });
    document.getElementById('return-list').addEventListener('click', function (event) {
        const button = event.target.closest('[data-rental-status]');
        if (button) {
            changeRentalStatus(Number(button.dataset.rentalId), button.dataset.rentalStatus);
        }
    });
    document.addEventListener('click', function (event) {
        const useButton = event.target.closest('#use-recommendations');
        if (useButton) {
            useRecommendations();
        }
        const aiButton = event.target.closest('[data-open-ai]');
        if (aiButton) {
            showView('ai');
        }
        const rentalsButton = event.target.closest('[data-open-rentals]');
        if (rentalsButton) {
            showView('rentals');
            loadAvailability();
        }
        const inventoryButton = event.target.closest('[data-open-inventory]');
        if (inventoryButton) {
            showView('equipment');
        }
    });

    initialize();
}());
