/**
 * Roles Module - Gestión de Roles y Permisos
 */
let roles = [];
let allPermissions = [];

document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await Promise.all([loadRoles(), loadPermissions()]);
    setupEventListeners();
});

async function loadRoles() {
    try {
        const response = await API.get('api/roles');
        if (response.success) {
            roles = response.data || [];
            renderRoles(roles);
        }
    } catch (error) { console.error('Error cargando roles:', error); }
}

async function loadPermissions() {
    try {
        const response = await API.get('api/permissions');
        if (response.success) {
            allPermissions = response.data || [];
        }
    } catch (error) { console.error('Error cargando permisos:', error); }
}

function renderRoles(list) {
    const tbody = document.getElementById('rolesTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="empty-state">No se encontraron roles</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(r => `
        <tr>
            <td>${r.id}</td>
            <td><strong>${r.name}</strong></td>
            <td>${r.description || '-'}</td>
            <td>${r.is_predefined ? '⭐ Sí' : '-'}</td>
            <td><span class="badge ${r.status === 'active' ? 'badge-success' : 'badge-danger'}">${r.status === 'active' ? 'Activo' : 'Inactivo'}</span></td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="editRole(${r.id})" title="Editar">✏️</button>
                    ${!r.is_predefined ? `<button class="btn-icon danger" onclick="deleteRole(${r.id})" title="Eliminar">🗑️</button>` : ''}
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnNewRole').addEventListener('click', () => openRoleModal());
    document.getElementById('btnSaveRole').addEventListener('click', saveRole);
    document.getElementById('searchInput').addEventListener('input', filterRoles);
}

function filterRoles() {
    const search = document.getElementById('searchInput').value.toLowerCase();
    const filtered = roles.filter(r => r.name.toLowerCase().includes(search));
    renderRoles(filtered);
}

function openRoleModal(role = null) {
    document.getElementById('modalTitle').textContent = role ? 'Editar Rol' : 'Nuevo Rol';
    document.getElementById('roleId').value = role?.id || '';
    document.getElementById('roleName').value = role?.name || '';
    document.getElementById('roleDescription').value = role?.description || '';
    document.getElementById('roleStatus').value = role?.status || 'active';
    renderPermissionCheckboxes(role?.permissions || []);
    document.getElementById('roleModal').style.display = 'flex';
}

function renderPermissionCheckboxes(assignedPermissions = []) {
    const container = document.getElementById('permissionsContainer');
    if (!allPermissions || allPermissions.length === 0) {
        container.innerHTML = '<p class="empty-state">No hay permisos registrados en el sistema.</p>';
        return;
    }
    // Agrupar por módulo
    const grouped = {};
    allPermissions.forEach(p => {
        if (!grouped[p.module]) grouped[p.module] = [];
        grouped[p.module].push(p);
    });

    let html = '';
    for (const [module, perms] of Object.entries(grouped)) {
        html += `<div class="permission-group"><h4>${module.charAt(0).toUpperCase() + module.slice(1)}</h4><div class="permission-items">`;
        perms.forEach(p => {
            const checked = assignedPermissions.some(ap => ap.id === p.id || ap === p.id) ? 'checked' : '';
            html += `
                <label class="permission-item">
                    <input type="checkbox" name="permissions" value="${p.id}" ${checked}>
                    <span>${p.action} <small>(${p.description || ''})</small></span>
                </label>
            `;
        });
        html += `</div></div>`;
    }
    container.innerHTML = html;
}

async function editRole(id) {
    // Obtener el rol con sus permisos actuales
    try {
        const response = await API.get(`api/roles/${id}`);
        if (response.success && response.data) {
            openRoleModal(response.data);
        }
    } catch (error) { console.error(error); }
}

async function saveRole() {
    const id = document.getElementById('roleId').value;
    const checkedBoxes = document.querySelectorAll('#permissionsContainer input[name="permissions"]:checked');
    const permissionIds = Array.from(checkedBoxes).map(cb => parseInt(cb.value));
    
    const data = {
        name: document.getElementById('roleName').value,
        description: document.getElementById('roleDescription').value,
        status: document.getElementById('roleStatus').value,
        permission_ids: permissionIds
    };
    
    if (!data.name) {
        UI.notify('El nombre del rol es obligatorio', 'warning');
        return;
    }
    try {
        const endpoint = id ? `api/roles/${id}` : 'api/roles';
        const method = id ? 'put' : 'post';
        const response = await API[method](endpoint, data);
        if (response.success) {
            closeModal('roleModal');
            await loadRoles();
        }
    } catch (error) {}
}

async function deleteRole(id) {
    if (!confirm('¿Estás seguro de eliminar este rol? (No se pueden eliminar roles predefinidos)')) return;
    try {
        const response = await API.delete(`api/roles/${id}`);
        if (response.success) await loadRoles();
    } catch (error) {}
}

function closeModal(id) { document.getElementById(id).style.display = 'none'; }