/**
 * Branches Module - Gestión de Sucursales
 */
let branches = [];
let companies = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await Promise.all([loadCompanies(), loadBranches()]);
    setupEventListeners();
});

async function loadCompanies() {
    try {
        const res = await API.get('api/companies');
        if (res.success) {
            companies = res.data || [];
            populateCompanySelects();
        }
    } catch (e) { console.error(e); }
}

async function loadBranches() {
    try {
        const res = await API.get('api/branches');
        if (res.success) {
            branches = res.data || [];
            renderBranches(branches);
        }
    } catch (e) { console.error(e); }
}

function populateCompanySelects() {
    const filter = document.getElementById('companyFilter');
    const form = document.getElementById('branchCompany');
    const opt = companies.map(c => `<option value="${c.id}">${c.business_name}</option>`).join('');
    filter.innerHTML = '<option value="">Todas las empresas</option>' + opt;
    form.innerHTML = '<option value="">Seleccionar...</option>' + opt;
}

function renderBranches(list) {
    const tbody = document.getElementById('branchesTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No se encontraron sucursales</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(b => `
        <tr>
            <td>${b.id}</td>
            <td><strong>${b.name}</strong></td>
            <td>${b.company_id}</td>
            <td>${b.address || '-'}</td>
            <td>${b.phone || '-'}</td>
            <td>${b.is_main ? '⭐ Principal' : '-'}</td>
            <td><span class="badge ${b.status === 'active' ? 'badge-success' : 'badge-danger'}">${b.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editBranch(${b.id})">✏️</button>
                    <button class="btn-icon danger" onclick="deleteBranch(${b.id})">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewBranch').addEventListener('click', () => openBranchModal());
    document.getElementById('btnSaveBranch').addEventListener('click', saveBranch);
    document.getElementById('searchInput').addEventListener('input', filterBranches);
    document.getElementById('companyFilter').addEventListener('change', filterBranches);
}

function filterBranches() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const company = document.getElementById('companyFilter').value;
    const filtered = branches.filter(b => 
        (b.name.toLowerCase().includes(search)) &&
        (!company || b.company_id == company)
    );
    renderBranches(filtered);
}

function openBranchModal(branch = null) {
    document.getElementById('modalTitle').textContent = branch ? 'Editar Sucursal' : 'Nueva Sucursal';
    document.getElementById('branchId').value = branch?.id || '';
    document.getElementById('branchCompany').value = branch?.company_id || '';
    document.getElementById('branchName').value = branch?.name || '';
    document.getElementById('branchAddress').value = branch?.address || '';
    document.getElementById('branchPhone').value = branch?.phone || '';
    document.getElementById('isMain').value = branch?.is_main || 0;
    document.getElementById('branchStatus').value = branch?.status || 'active';
    document.getElementById('branchModal').style.display = 'flex';
}

async function editBranch(id) {
    const branch = branches.find(b => b.id === id);
    if (branch) openBranchModal(branch);
}

async function saveBranch() {
    const id = document.getElementById('branchId').value;
    const data = {
        company_id: document.getElementById('branchCompany').value,
        name: document.getElementById('branchName').value,
        address: document.getElementById('branchAddress').value,
        phone: document.getElementById('branchPhone').value,
        is_main: parseInt(document.getElementById('isMain').value),
        status: document.getElementById('branchStatus').value
    };
    if (!data.company_id || !data.name) {
        UI.notify('Empresa y nombre son obligatorios', 'warning');
        return;
    }
    try {
        const endpoint = id ? `api/branches/${id}` : 'api/branches';
        const method = id ? 'put' : 'post';
        const res = await API[method](endpoint, data);
        if (res.success) {
            closeModal('branchModal');
            await loadBranches();
        }
    } catch (e) {}
}

async function deleteBranch(id) {
    if (!confirm('¿Eliminar esta sucursal?')) return;
    try {
        const res = await API.delete(`api/branches/${id}`);
        if (res.success) await loadBranches();
    } catch (e) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }