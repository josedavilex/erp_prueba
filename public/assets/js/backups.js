/**
 * Backups Module - Gestión de Respaldo General y por Empresa
 */
document.addEventListener('DOMContentLoaded', async () => {
    if (!Auth.requireAuth()) return;
    await loadBackups();
    setupEventListeners();
});

async function loadBackups() {
    try {
        const response = await API.get('api/database-backups');
        if (response.success) {
            renderBackups(response.data || []);
        }
    } catch (error) {
        console.error('Error cargando backups:', error);
    }
}

function renderBackups(list) {
    const tbody = document.getElementById('backupsTableBody');
    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No hay backups registrados.</td></tr>';
        return;
    }
    tbody.innerHTML = list.map(b => `
        <tr>
            <td>${b.id}</td>
            <td><strong>${b.file_name}</strong></td>
            <td>${parseFloat(b.file_size_kb).toFixed(2)} KB</td>
            <td>${b.backup_type === 'automated' ? '🤖 Automático' : '👤 Manual'}</td>
            <td><span class="badge ${b.status === 'completed' ? 'badge-success' : b.status === 'restored' ? 'badge-info' : 'badge-danger'}">${b.status}</span></td>
            <td>${new Date(b.created_at).toLocaleString('es-PE')}</td>
            <td>
                <div class="action-btns">
                    <button class="btn-icon" onclick="downloadBackup(${b.id})" title="Descargar">⬇️</button>
                    <button class="btn-icon danger" onclick="deleteBackup(${b.id})" title="Eliminar">🗑️</button>
                </div>
            </td>
        </tr>
    `).join('');
}

function setupEventListeners() {
    document.getElementById('btnBackupGeneral').addEventListener('click', () => createBackup('general'));
    document.getElementById('btnBackupCompany').addEventListener('click', () => createBackup('company'));
}

async function createBackup(type) {
    const data = { type: type };
    const message = type === 'general' 
        ? 'Se generará un backup de toda la base de datos. ¿Continuar?' 
        : 'Se generará un backup solo de los datos de tu empresa actual. ¿Continuar?';

    if (!confirm(message)) return;

    try {
        const response = await API.post('api/database-backups', data);
        if (response.success) {
            UI.notify('✅ Backup generado exitosamente.', 'success');
            await loadBackups();
        }
    } catch (error) {
        // Error ya manejado por UI
    }
}

async function downloadBackup(id) {
    try {
        // Descarga directa mediante fetch
        window.location.href = `/erp_db/public/api/database-backups/${id}/download`;
        // Alternativa con fetch:
        // const response = await API.get(`api/database-backups/${id}/download`, true);
    } catch (error) {
        UI.notify('Error al descargar el backup.', 'error');
    }
}

async function deleteBackup(id) {
    if (!confirm('¿Estás seguro de eliminar este archivo de backup?')) return;
    try {
        const response = await API.delete(`api/database-backups/${id}`);
        if (response.success) {
            UI.notify('🗑️ Backup eliminado.', 'info');
            await loadBackups();
        }
    } catch (error) {
        // Error ya manejado por UI
    }
}