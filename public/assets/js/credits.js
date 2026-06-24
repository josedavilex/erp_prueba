/**
 * Credits Module - Gestión de Créditos y Cobranzas
 */
let credits = [];
let currentFilter = 'all';

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadCredits('all');
    setupEventListeners();
});

async function loadCredits(filter = 'all') {
    currentFilter = filter;
    const endpoint = filter === 'overdue' ? 'api/credits/overdue' : 'api/credits';
    try {
        const response = await API.get(endpoint);
        if (response.success) {
            credits = response.data || [];
            renderCredits(credits);
            updateSummary(credits);
        }
    } catch (error) { console.error('Error cargando créditos:', error); }
}

function renderCredits(list) {
    const tbody = document.getElementById('creditsTableBody');
    if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="9" class="empty-state">No hay créditos ${currentFilter === 'overdue' ? 'vencidos' : 'registrados'}</td></tr>`;
        return;
    }
    tbody.innerHTML = list.map(c => {
        const pending = parseFloat(c.total_debt || 0) - parseFloat(c.paid_amount || 0);
        const isOverdue = c.days_overdue > 0 && c.status === 'pending';
        return `
            <tr>
                <td>${c.id}</td>
                <td><strong>${c.customer_name || 'Cliente'}</strong></td>
                <td>${c.series || ''}-${c.sale_number || ''}</td>
                <td>S/ ${parseFloat(c.total_debt || 0).toFixed(2)}</td>
                <td>S/ ${parseFloat(c.paid_amount || 0).toFixed(2)}</td>
                <td class="value-cell">S/ ${pending.toFixed(2)}</td>
                <td>${new Date(c.due_date).toLocaleDateString('es-PE')}</td>
                <td>
                    <span class="badge ${c.status === 'paid' ? 'badge-success' : isOverdue ? 'badge-danger' : 'badge-warning'}">
                        ${c.status === 'paid' ? '✅ Pagado' : isOverdue ? '⚠️ Moroso' : '⏳ Pendiente'}
                    </span>
                </td>
                <td>
                    <div class="action-btns">
                        ${c.status !== 'paid' ? `<button class="btn-icon" onclick="openPaymentModal(${c.id})" title="Registrar Abono">💰</button>` : ''}
                    </div>
                </td>
            </tr>
        `;
    }).join('');
}

function updateSummary(list) {
    let totalPending = 0;
    let overdueCount = 0;
    list.forEach(c => {
        if (c.status !== 'paid') {
            const pending = parseFloat(c.total_debt || 0) - parseFloat(c.paid_amount || 0);
            totalPending += pending;
            if (c.days_overdue > 0) overdueCount++;
        }
    });
    document.getElementById('totalPendingDebt').textContent = `S/ ${totalPending.toFixed(2)}`;
    document.getElementById('totalOverdueCount').textContent = overdueCount;
}

function setupEventListeners() {
    document.getElementById('btnShowOverdue').addEventListener('click', () => loadCredits('overdue'));
    document.getElementById('btnShowAll').addEventListener('click', () => loadCredits('all'));
    document.getElementById('searchInput').addEventListener('input', filterCredits);
    document.getElementById('btnSavePayment').addEventListener('click', savePayment);
}

function filterCredits() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const filtered = credits.filter(c => 
        (c.customer_name && c.customer_name.toLowerCase().includes(search)) ||
        (c.document_number && c.document_number.includes(search))
    );
    renderCredits(filtered);
    updateSummary(filtered);
}

function openPaymentModal(id) {
    document.getElementById('creditId').value = id;
    document.getElementById('paymentAmount').value = '';
    document.getElementById('paymentModal').style.display = 'flex';
}

async function savePayment() {
    const id = document.getElementById('creditId').value;
    const amount = parseFloat(document.getElementById('paymentAmount').value);
    if (!amount || amount <= 0) {
        UI.notify('Ingrese un monto válido mayor a 0.', 'warning');
        return;
    }
    try {
        const response = await API.post(`api/credits/${id}/payment`, { amount: amount });
        if (response.success) {
            closeModal('paymentModal');
            await loadCredits(currentFilter);
        }
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }