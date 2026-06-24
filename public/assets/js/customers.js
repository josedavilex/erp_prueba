/**
 * Customers Module - Gestión de Clientes
 */
let customers = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadCustomers();
    setupEventListeners();
});

async function loadCustomers() {
    try {
        const response = await API.get('api/customers');
        if (response.success) {
            customers = response.data || [];
            renderCustomers(customers);
        }
    } catch (error) {
        console.error('Error cargando clientes:', error);
    }
}

function renderCustomers(list) {
    const tbody = document.getElementById('customersTableBody');
    
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="empty-state">No se encontraron clientes</td></tr>';
        return;
    }
    
    tbody.innerHTML = list.map(c => `
        <tr>
            <td>${c.id}</td>
            <td><strong>${c.name}</strong></td>
            <td>${c.document_type}: ${c.document_number}</td>
            <td>${c.email || '-'}</td>
            <td>${c.phone || '-'}</td>
            <td>S/ ${parseFloat(c.credit_limit || 0).toFixed(2)}</td>
            <td><span class="badge ${c.status === 'active' ? 'badge-success' : 'badge-danger'}">${c.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editCustomer(${c.id})" title="Editar">✏️</button>
                    <button class="btn-icon danger" onclick="deleteCustomer(${c.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewCustomer').addEventListener('click', () => openCustomerModal());
    document.getElementById('searchInput').addEventListener('input', filterCustomers);
    document.getElementById('btnSaveCustomer').addEventListener('click', saveCustomer);
    
    // 🛑 EVENTO DE BÚSQUEDA MANUAL POR BOTÓN
    document.getElementById('btnSearchDoc').addEventListener('click', searchDocumentByAPI);
    // 🛑 EVENTO DE BÚSQUEDA AUTOMÁTICA AL SALIR DEL CAMPO (blur)
    document.getElementById('docNumber').addEventListener('blur', searchDocumentByAPI);
    document.getElementById('docNumber').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            searchDocumentByAPI();
        }
    });
}

function filterCustomers() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const filtered = customers.filter(c => 
        c.name.toLowerCase().includes(search) || 
        c.document_number.includes(search) ||
        (c.phone && c.phone.includes(search))
    );
    renderCustomers(filtered);
}

function openCustomerModal(customer = null) {
    document.getElementById('modalTitle').textContent = customer ? 'Editar Cliente' : 'Nuevo Cliente';
    document.getElementById('customerId').value = customer?.id || '';
    document.getElementById('docType').value = customer?.document_type || 'DNI';
    document.getElementById('docNumber').value = customer?.document_number || '';
    document.getElementById('customerName').value = customer?.name || '';
    document.getElementById('customerEmail').value = customer?.email || '';
    document.getElementById('customerPhone').value = customer?.phone || '';
    document.getElementById('customerAddress').value = customer?.address || '';
    document.getElementById('creditLimit').value = customer?.credit_limit || 0;
    document.getElementById('status').value = customer?.status || 'active';
    
    document.getElementById('customerModal').style.display = 'flex';
}

async function editCustomer(id) {
    const customer = customers.find(c => c.id === id);
    if (customer) openCustomerModal(customer);
}

// 🛑 NUEVA FUNCIÓN CON MANEJO DE ESTADO DE CARGA
async function searchDocumentByAPI() {
    const docType = document.getElementById('docType').value;
    const docNumber = document.getElementById('docNumber').value.trim();
    const modalTitle = document.getElementById('modalTitle').textContent;
    const searchBtn = document.getElementById('btnSearchDoc');

    // Solo buscar si estamos en modo "Nuevo" y el número es válido
    if (modalTitle !== 'Nuevo Cliente' || docNumber.length < 8) return;

    // Cambiar el botón a estado de carga
    const originalBtnText = searchBtn.innerHTML;
    searchBtn.innerHTML = '⏳ Buscando...';
    searchBtn.disabled = true;

    try {
        // Enviamos la petición a nuestro propio Backend
        const response = await API.post('api/customers/search-document', {
            document_type: docType,
            document_number: docNumber
        });

        if (response.success && response.data) {
            const data = response.data;
            if (data.name) {
                document.getElementById('customerName').value = data.name;
                document.getElementById('customerAddress').value = data.address || '';
                UI.notify('✅ Datos encontrados automáticamente.', 'success');
            } else {
                UI.notify('ℹ️ No se encontraron datos públicos para este documento.', 'info');
                document.getElementById('customerName').value = '';
                document.getElementById('customerAddress').value = '';
            }
        } else {
            UI.notify(response.message || 'No se encontraron datos.', 'warning');
            document.getElementById('customerName').value = '';
            document.getElementById('customerAddress').value = '';
        }
    } catch (error) {
        console.warn('Error al conectar con el proxy interno:', error);
        UI.notify('❌ Error al consultar el documento. Asegúrese de que la extensión cURL esté activa en XAMPP.', 'error');
        document.getElementById('customerName').value = '';
        document.getElementById('customerAddress').value = '';
    } finally {
        // Restaurar el botón
        searchBtn.innerHTML = originalBtnText;
        searchBtn.disabled = false;
    }
}

async function saveCustomer() {
    const id = document.getElementById('customerId').value;
    const data = {
        document_type: document.getElementById('docType').value,
        document_number: document.getElementById('docNumber').value,
        name: document.getElementById('customerName').value,
        email: document.getElementById('customerEmail').value,
        phone: document.getElementById('customerPhone').value,
        address: document.getElementById('customerAddress').value,
        credit_limit: parseFloat(document.getElementById('creditLimit').value) || 0,
        status: document.getElementById('status').value,
        type: 'customer'
    };
    
    if (!data.document_number || !data.name) {
        UI.notify('Documento y Nombre son obligatorios', 'warning');
        return;
    }
    
    try {
        const endpoint = id ? `api/customers/${id}` : 'api/customers';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, data);
        
        if (response.success) {
            closeModal('customerModal');
            await loadCustomers();
        }
    } catch (error) {
        // El error ya es manejado por el Toast en API
    }
}

async function deleteCustomer(id) {
    if (!confirm('¿Estás seguro de eliminar este cliente?')) return;
    
    try {
        const response = await API.delete(`api/customers/${id}`);
        if (response.success) {
            await loadCustomers();
        }
    } catch (error) {
        // El error ya es manejado por el Toast en API
    }
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}