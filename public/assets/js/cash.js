/**
 * Cash Module - Gestión de Cajas Registradoras y Sesiones de Caja
 */
let registers = [];
let sessions = [];
let branches = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadBranches();
    await loadRegisters();
    await loadSessions();
    setupEventListeners();
});

async function loadBranches() {
    try {
        const response = await API.get('api/branches');
        if (response.success) {
            branches = response.data || [];
            const select = document.getElementById('registerBranch');
            if (select) {
                select.innerHTML = '<option value="">Seleccionar sucursal...</option>' + branches.map(b => `<option value="${b.id}">${b.name}</option>`).join('');
            }
        }
    } catch (error) { console.error('Error cargando sucursales:', error); }
}

async function loadRegisters() {
    try {
        const response = await API.get('api/cash/registers');
        if (response.success) {
            registers = response.data || [];
            renderRegisters(registers);
        }
    } catch (error) { console.error('Error cargando cajas:', error); }
}

async function loadSessions() {
    try {
        const response = await API.get('api/cash/sessions');
        if (response.success) {
            sessions = response.data || [];
            renderSessions(sessions);
            updateOpenSessionStatus(sessions);
        }
    } catch (error) { console.error('Error cargando sesiones:', error); }
}

function renderRegisters(list) {
    const tbody = document.getElementById('registersTableBody');
    if (!tbody) return;
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="empty-state">No hay cajas registradoras</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(r => `
        <tr>
            <td>${r.id}</td>
            <td><strong>${r.name}</strong></td>
            <td>${r.branch_name || r.branch_id || '-'}</td>
            <td><span class="badge ${r.status === 'active' ? 'badge-success' : 'badge-danger'}">${r.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon ${r.has_open_session ? 'disabled' : ''}" onclick="openSession(${r.id})" title="Abrir Caja" ${r.has_open_session ? 'disabled' : ''}>🔓</button>
                    <button class="btn-icon" onclick="editRegister(${r.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteRegister(${r.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function renderSessions(list) {
    const tbody = document.getElementById('sessionsTableBody');
    if (!tbody) return;
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No hay sesiones de caja</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(s => `
        <tr>
            <td>${s.id}</td>
            <td>${s.register_name || s.cash_register_id || '-'}</td>
            <td>${s.user_name || s.user_id || '-'}</td>
            <td>${s.created_at ? new Date(s.created_at).toLocaleString('es-PE') : '-'}</td>
            <td>${s.closed_at ? new Date(s.closed_at).toLocaleString('es-PE') : '-'}</td>
            <td>S/ ${parseFloat(s.opening_amount || 0).toFixed(2)}</td>
            <td>S/ ${parseFloat(s.closing_amount || 0).toFixed(2)}</td>
            <td><span class="badge ${s.status === 'open' ? 'badge-success' : 'badge-secondary'}">${s.status === 'open' ? 'Abierta' : 'Cerrada'}</span></td>
        </tr>
    `).join('');
}

function updateOpenSessionStatus(sessionsList) {
    const openSession = sessionsList.find(s => s.status === 'open');
    const openCard = document.getElementById('openSessionCard');
    const closedCard = document.getElementById('closedSessionCard');
    if (openSession) {
        if (openCard) { openCard.style.display = 'block';
            openCard.querySelector('#sessionDetails').innerHTML = `
                <div><strong>Caja Abierta - Sesión #${openSession.id}</strong></div>
                <div style="font-size:0.9rem; color:var(--text-secondary);">Apertura: S/ ${parseFloat(openSession.opening_amount || 0).toFixed(2)} | Caja: ${openSession.register_name || openSession.cash_register_id} | Usuario: ${openSession.user_name || openSession.user_id}</div>
            `; }
        if (closedCard) closedCard.style.display = 'none';
    } else {
        if (openCard) openCard.style.display = 'none';
        if (closedCard) closedCard.style.display = 'block';
    }
}

function setupEventListeners() {
    const btnNewRegister = document.getElementById('btnNewRegister');
    if (btnNewRegister) btnNewRegister.addEventListener('click', () => openRegisterModal());

    const btnSaveRegister = document.getElementById('btnSaveRegister');
    if (btnSaveRegister) btnSaveRegister.addEventListener('click', saveRegister);

    const btnOpenSession = document.getElementById('btnOpenSession');
    if (btnOpenSession) btnOpenSession.addEventListener('click', () => {
        const registerId = prompt('Ingresa el ID de la Caja Registradora que deseas abrir:');
        if (registerId) openSession(parseInt(registerId));
    });

    document.getElementById('btnCloseSession').addEventListener('click', () => {
        const sessionId = sessions.find(s => s.status === 'open')?.id;
        if (sessionId) openCloseSessionModal(sessionId);
        else UI.notify('No hay sesión abierta.', 'error');
    });

    document.getElementById('btnCancelCloseSession').addEventListener('click', () => closeModal('closeSessionModal'));
    document.getElementById('btnConfirmClose').addEventListener('click', closeSession);
    document.getElementById('btnAddExpense').addEventListener('click', addExpenseRow);
    document.getElementById('btnAddBreakdown').addEventListener('click', addBreakdownRow);
}

function openRegisterModal(register = null) {
    document.getElementById('registerModal').style.display = 'flex';
    document.getElementById('registerId').value = register?.id || '';
    document.getElementById('registerName').value = register?.name || '';
    const branchSelect = document.getElementById('registerBranch');
    if (register && branchSelect) branchSelect.value = register.branch_id;
}

async function saveRegister() {
    const id = document.getElementById('registerId').value;
    const branchId = document.getElementById('registerBranch').value;
    const name = document.getElementById('registerName').value;
    if (!branchId || !name) { UI.notify('Sucursal y nombre son obligatorios', 'warning'); return; }
    try {
        const endpoint = id ? `api/cash/registers/${id}` : 'api/cash/registers';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, { branch_id: branchId, name: name });
        if (response.success) {
            closeModal('registerModal');
            await loadRegisters();
        }
    } catch (error) {}
}

async function editRegister(id) {
    const register = registers.find(r => r.id === id);
    if (register) openRegisterModal(register);
}

async function deleteRegister(id) {
    if (!confirm('¿Eliminar esta caja registradora?')) return;
    try {
        const response = await API.delete(`api/cash/registers/${id}`);
        if (response.success) await loadRegisters();
    } catch (error) {}
}

async function openSession(registerId) {
    const register = registers.find(r => r.id === registerId);
    if (!register) { UI.notify('Caja registradora no encontrada', 'error'); return; }
    const openingAmount = prompt(`Ingresa el monto de apertura para ${register.name}:`, '100.00');
    if (openingAmount === null) return;
    try {
        const response = await API.post('api/cash/sessions/open', {
            cash_register_id: registerId,
            opening_amount: parseFloat(openingAmount) || 0
        });
        if (response.success) {
            UI.notify('✅ Caja abierta exitosamente', 'success');
            await loadSessions();
            await loadRegisters();
        }
    } catch (error) {}
}

function openCloseSessionModal(sessionId) {
    document.getElementById('closeSessionId').value = sessionId;
    document.getElementById('closingAmount').value = '';
    document.getElementById('closeObservations').value = '';
    document.getElementById('expensesList').innerHTML = '';
    document.getElementById('breakdownList').innerHTML = '';
    document.getElementById('closeSessionModal').style.display = 'flex';
}

function addExpenseRow() {
    const container = document.getElementById('expensesList');
    const row = document.createElement('div');
    row.className = 'expense-row';
    row.innerHTML = `
        <input type="text" placeholder="Concepto" class="expense-concept">
        <input type="number" placeholder="Monto" class="expense-amount">
        <button type="button" class="btn-icon danger" onclick="this.closest('.expense-row').remove()">✕</button>
    `;
    container.appendChild(row);
}

function addBreakdownRow() {
    const container = document.getElementById('breakdownList');
    const row = document.createElement('div');
    row.className = 'breakdown-row';
    row.innerHTML = `
        <input type="number" placeholder="Denominación" class="breakdown-denom">
        <input type="number" placeholder="Cantidad" class="breakdown-count">
        <button type="button" class="btn-icon danger" onclick="this.closest('.breakdown-row').remove()">✕</button>
    `;
    container.appendChild(row);
}

async function closeSession() {
    const sessionId = document.getElementById('closeSessionId').value;
    if (!sessionId) { UI.notify('No hay sesión abierta para cerrar', 'error'); return; }
    const closingAmount = parseFloat(document.getElementById('closingAmount').value);
    if (isNaN(closingAmount)) { UI.notify('El monto de cierre es obligatorio', 'warning'); return; }
    const expenses = [];
    document.querySelectorAll('#expensesList .expense-row').forEach(row => {
        const concept = row.querySelector('.expense-concept').value;
        const amount = parseFloat(row.querySelector('.expense-amount').value);
        if (concept && amount > 0) expenses.push({ concept, amount });
    });
    const breakdown = {};
    document.querySelectorAll('#breakdownList .breakdown-row').forEach(row => {
        const denom = parseFloat(row.querySelector('.breakdown-denom').value);
        const count = parseInt(row.querySelector('.breakdown-count').value) || 0;
        if (denom > 0 && count > 0) breakdown[denom] = count;
    });
    try {
        const response = await API.post(`api/cash/sessions/${sessionId}/close`, {
            closing_amount: closingAmount,
            observations: document.getElementById('closeObservations').value,
            expenses: expenses,
            breakdown: breakdown
        });
        if (response.success) {
            UI.notify('✅ Caja cerrada exitosamente', 'success');
            closeModal('closeSessionModal');
            await loadSessions();
            await loadRegisters();
        }
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }