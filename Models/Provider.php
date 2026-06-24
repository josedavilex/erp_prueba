/**
 * Providers Module - Gestión de Proveedores con Búsqueda por Documento
 */
let providers = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadProviders();
    setupEventListeners();
});

async function loadProviders() {
    try {
        const response = await API.get('api/providers');
        if (response.success) {
            providers = response.data || [];
            renderProviders(providers);
        }
    } catch (error) {
        console.error('Error cargando proveedores:', error);
    }
}

function renderProviders(list) {
    const tbody = document.getElementById('providersTableBody');
    
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No se encontraron proveedores</td></tr>';
        return;
    }
    
    tbody.innerHTML = list.map(p => `
        <tr>
            <td>${p.id}</td>
            <td><strong>${p.name}</strong></td>
            <td>${p.document_type}: ${p.document_number}</td>
            <td>${p.email || '-'}</td>
            <td>${p.phone || '-'}</td>
            <td><span class="badge ${p.status === 'active' ? 'badge-success' : 'badge-danger'}">${p.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editProvider(${p.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteProvider(${p.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewProvider').addEventListener('click', () => openProviderModal());
    document.getElementById('searchInput').addEventListener('input', filterProviders);
    document.getElementById('btnSaveProvider').addEventListener('click', saveProvider);
    
    // 🛑 EVENTO DE BÚSQUEDA MANUAL POR BOTÓN
    document.getElementById('btnSearchDoc').addEventListener('click', searchDocumentByAPI);
    document.getElementById('docNumber').addEventListener('blur', searchDocumentByAPI);
    document.getElementById('docNumber').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            searchDocumentByAPI();
        }
    });
}

function filterProviders() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const filtered = providers.filter(p => 
        p.name.toLowerCase().includes(search) || 
        p.document_number.includes(search) ||
        (p.phone && p.phone.includes(search))
    );
    renderProviders(filtered);
}

function openProviderModal(provider = null) {
    document.getElementById('modalTitle').textContent = provider ? 'Editar Proveedor' : 'Nuevo Proveedor';
    document.getElementById('providerId').value = provider?.id || '';
    document.getElementById('docType').value = provider?.document_type || 'RUC';
    document.getElementById('docNumber').value = provider?.document_number || '';
    document.getElementById('providerName').value = provider?.name || '';
    document.getElementById('providerEmail').value = provider?.email || '';
    document.getElementById('providerPhone').value = provider?.phone || '';
    document.getElementById('providerAddress').value = provider?.address || '';
    document.getElementById('status').value = provider?.status || 'active';
    
    document.getElementById('providerModal').style.display = 'flex';
}

async function editProvider(id) {
    const provider = providers.find(p => p.id === id);
    if (provider) openProviderModal(provider);
}

async function searchDocumentByAPI() {
    const docType = document.getElementById('docType').value;
    const docNumber = document.getElementById('docNumber').value.trim();
    const modalTitle = document.getElementById('modalTitle').textContent;
    const searchBtn = document.getElementById('btnSearchDoc');

    if (modalTitle !== 'Nuevo Proveedor' || docNumber.length < 8) return;

    const originalBtnText = searchBtn.innerHTML;
    searchBtn.innerHTML = '⏳ Buscando...';
    searchBtn.disabled = true;

    try {
        const response = await API.post('api/providers/search-document', {
            document_type: docType,
            document_number: docNumber
        });

        if (response.success && response.data) {
            const data = response.data;
            if (data.name) {
                document.getElementById('providerName').value = data.name;
                document.getElementById('providerAddress').value = data.address || '';
                UI.notify('✅ Datos encontrados automáticamente.', 'success');
            } else {
                UI.notify('ℹ️ No se encontraron datos públicos para este documento.', 'info');
                document.getElementById('providerName').value = '';
                document.getElementById('providerAddress').value = '';
            }
        } else {
            UI.notify(response.message || 'No se encontraron datos.', 'warning');
            document.getElementById('providerName').value = '';
            document.getElementById('providerAddress').value = '';
        }
    } catch (error) {
        console.warn('Error al conectar con el proxy interno:', error);
        UI.notify('❌ Error al consultar el documento. Asegúrese de que la extensión cURL esté activa en XAMPP.', 'error');
        document.getElementById('providerName').value = '';
        document.getElementById('providerAddress').value = '';
    } finally {
        searchBtn.innerHTML = originalBtnText;
        searchBtn.disabled = false;
    }
}

async function saveProvider() {
    const id = document.getElementById('providerId').value;
    const data = {
        document_type: document.getElementById('docType').value,
        document_number: document.getElementById('docNumber').value,
        name: document.getElementById('providerName').value,
        email: document.getElementById('providerEmail').value,
        phone: document.getElementById('providerPhone').value,
        address: document.getElementById('providerAddress').value,
        status: document.getElementById('status').value,
        type: 'supplier'
    };
    
    if (!data.document_number || !data.name) {
        UI.notify('Documento y Nombre son obligatorios', 'warning');
        return;
    }
    
    try {
        const endpoint = id ? `api/providers/${id}` : 'api/providers';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, data);
        
        if (response.success) {
            closeModal('providerModal');
            await loadProviders();
        }
    } catch (error) {
        // El error ya es manejado por el Toast en API
    }
}

async function deleteProvider(id) {
    if (!confirm('¿Estás seguro de eliminar este proveedor?')) return;
    
    try {
        const response = await API.delete(`api/providers/${id}`);
        if (response.success) {
            await loadProviders();
        }
    } catch (error) {
        // El error ya es manejado por el Toast en API
    }
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}