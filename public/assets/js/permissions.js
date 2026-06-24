/**
 * Permissions Module - Visualización de Permisos
 */
document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadPermissions();
});

async function loadPermissions() {
    try {
        const response = await API.get('api/permissions');
        if (response.success) {
            const permissions = response.data || [];
            renderPermissions(permissions);
        }
    } catch (error) { console.error('Error cargando permisos:', error); }
}

function renderPermissions(list) {
    const tbody = document.getElementById('permissionsTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="empty-state">No hay permisos registrados</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(p => `
        <tr>
            <td>${p.id}</td>
            <td><span class="badge badge-info">${p.module}</span></td>
            <td><strong>${p.action}</strong></td>
            <td>${p.description || '-'}</td>
        </tr>
    `).join('');
}