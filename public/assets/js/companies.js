/**
 * Companies Module - Gestión de Empresas
 */
let companies = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadCompanies();
    setupEventListeners();
});

async function loadCompanies() {
    try {
        const response = await API.get('api/companies');
        if (response.success) {
            companies = response.data || [];
            renderCompanies(companies);
        }
    } catch (error) {
        console.error('Error cargando empresas:', error);
    }
}

function renderCompanies(list) {
    const tbody = document.getElementById('companiesTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No se encontraron empresas</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(c => `
        <tr>
            <td>${c.id}</td>
            <td><strong>${c.ruc}</strong></td>
            <td>${c.business_name}</td>
            <td>${c.trade_name || '-'}</td>
            <td>${c.email || '-'}</td>
            <td><span class="badge ${c.status === 'active' ? 'badge-success' : 'badge-danger'}">${c.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editCompany(${c.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteCompany(${c.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewCompany').addEventListener('click', () => openCompanyModal());
    document.getElementById('searchInput').addEventListener('input', filterCompanies);
    document.getElementById('btnSaveCompany').addEventListener('click', saveCompany);
}

function filterCompanies() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const filtered = companies.filter(c => 
        c.ruc.includes(search) || 
        c.business_name.toLowerCase().includes(search)
    );
    renderCompanies(filtered);
}

function openCompanyModal(company = null) {
    document.getElementById('modalTitle').textContent = company ? 'Editar Empresa' : 'Nueva Empresa';
    document.getElementById('companyId').value = company?.id || '';
    document.getElementById('ruc').value = company?.ruc || '';
    document.getElementById('businessName').value = company?.business_name || '';
    document.getElementById('tradeName').value = company?.trade_name || '';
    document.getElementById('companyEmail').value = company?.email || '';
    document.getElementById('companyPhone').value = company?.phone || '';
    document.getElementById('companyAddress').value = company?.address || '';
    document.getElementById('currencySymbol').value = company?.currency_symbol || 'S/';
    document.getElementById('igvPercentage').value = company?.igv_percentage || 18.00;
    document.getElementById('companyStatus').value = company?.status || 'active';
    document.getElementById('companyModal').style.display = 'flex';
}

async function editCompany(id) {
    const company = companies.find(c => c.id === id);
    if (company) openCompanyModal(company);
}

async function saveCompany() {
    const id = document.getElementById('companyId').value;
    const data = {
        ruc: document.getElementById('ruc').value,
        business_name: document.getElementById('businessName').value,
        trade_name: document.getElementById('tradeName').value,
        email: document.getElementById('companyEmail').value,
        phone: document.getElementById('companyPhone').value,
        address: document.getElementById('companyAddress').value,
        currency_symbol: document.getElementById('currencySymbol').value,
        igv_percentage: parseFloat(document.getElementById('igvPercentage').value) || 18.00,
        status: document.getElementById('companyStatus').value
    };
    if (!data.ruc || !data.business_name) {
        UI.notify('RUC y Razón Social son obligatorios', 'warning');
        return;
    }
    try {
        const endpoint = id ? `api/companies/${id}` : 'api/companies';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, data);
        if (response.success) {
            closeModal('companyModal');
            await loadCompanies();
        }
    } catch (error) {}
}

async function deleteCompany(id) {
    if (!confirm('¿Estás seguro de eliminar esta empresa?')) return;
    try {
        const response = await API.delete(`api/companies/${id}`);
        if (response.success) await loadCompanies();
    } catch (error) {}
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}