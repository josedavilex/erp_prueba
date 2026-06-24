/**
 * Orden Queue Module - ERP TUMI
 */

function getToken() {
    return localStorage.getItem('token');
}

async function loadOrders() {
    try {
        const response = await fetch('/erp_db/public/api/orders', {
            method: 'GET',
            headers: {
                'Authorization': 'Bearer ' + getToken(),
                'Content-Type': 'application/json'
            }
        });

        if (!response.ok) throw new Error('Error al cargar pedidos');
        const result = await response.json();

        if (result.status === 'success') {
            renderOrders(result.data);
        } else {
            console.error('API error:', result.message);
        }
    } catch (error) {
        console.error('Fetch error:', error);
    }
}

function renderOrders(orders) {
    // Limpiar columnas
    document.getElementById('orders-pending').innerHTML = '';
    document.getElementById('orders-preparing').innerHTML = '';
    document.getElementById('orders-ready').innerHTML = '';
    document.getElementById('orders-delivered').innerHTML = '';

    if (!orders || orders.length === 0) {
        document.querySelectorAll('.order-column').forEach(col => {
            col.innerHTML += `<div class="empty-msg">Sin pedidos</div>`;
        });
        return;
    }

    orders.forEach(order => {
        const card = document.createElement('div');
        card.className = `order-card ${order.status}`;
        
        const date = new Date(order.created_at);
        const timeStr = date.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' });

        // Generar items HTML
        let itemsHtml = '';
        if (order.items && order.items.length > 0) {
            itemsHtml = order.items.map(item => 
                `<div>${item.quantity} x ${item.product_name || 'Producto ID ' + item.product_id}</div>`
            ).join('');
        } else {
            itemsHtml = '<div class="text-muted">Sin detalles</div>';
        }

        card.innerHTML = `
            <div class="d-flex justify-between">
                <span class="order-id">Pedido #${order.id}</span>
                <span class="timestamp">${timeStr}</span>
            </div>
            <h4>${order.table_number ? 'Mesa ' + order.table_number : order.order_type || 'Local'}</h4>
            <div class="order-items">${itemsHtml}</div>
            <div class="order-actions">
                ${renderStatusButtons(order)}
            </div>
        `;

        // Append a la columna correspondiente
        const column = document.getElementById(`orders-${order.status}`);
        if (column) {
            column.appendChild(card);
        }
    });
}

function renderStatusButtons(order) {
    let buttons = '';
    
    if (order.status === 'pending') {
        buttons += `<button class="btn btn-status" onclick="updateOrderStatus(${order.id}, 'preparing')">Tomar</button>`;
        buttons += `<button class="btn btn-delete" onclick="deleteOrder(${order.id})">Eliminar</button>`;
    } else if (order.status === 'preparing') {
        buttons += `<button class="btn btn-success" onclick="updateOrderStatus(${order.id}, 'ready')">Terminado</button>`;
    } else if (order.status === 'ready') {
        buttons += `<button class="btn btn-success" onclick="updateOrderStatus(${order.id}, 'delivered')">Entregado</button>`;
    } else if (order.status === 'delivered') {
        buttons += `<span class="text-muted">Completado</span>`;
    }
    return buttons;
}

async function updateOrderStatus(id, status) {
    try {
        const response = await fetch(`/erp_db/public/api/orders/${id}/status`, {
            method: 'PUT',
            headers: {
                'Authorization': 'Bearer ' + getToken(),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ status: status })
        });

        if (!response.ok) throw new Error('Error al actualizar estado');
        await response.json();
        loadOrders(); // Recargar vista
        playNotification();
    } catch (error) {
        console.error('Error:', error);
        alert('Error al cambiar estado: ' + error.message);
    }
}

async function deleteOrder(id) {
    if (!confirm('¿Estás seguro de eliminar este pedido? (Solo pendientes)')) return;

    try {
        const response = await fetch(`/erp_db/public/api/orders/${id}`, {
            method: 'DELETE',
            headers: {
                'Authorization': 'Bearer ' + getToken()
            }
        });

        if (!response.ok) throw new Error('Error al eliminar');
        await response.json();
        loadOrders();
    } catch (error) {
        console.error('Error:', error);
        alert('Error al eliminar: ' + error.message);
    }
}

function playNotification() {
    const audio = document.getElementById('notificationSound');
    if (audio) {
        audio.currentTime = 0;
        audio.play().catch(() => {});
    }
}

// Cargar cada 5 segundos (para simular tiempo real sin WebSockets complejos)
document.addEventListener('DOMContentLoaded', () => {
    // Crear elemento de audio para notificaciones
    const audioEl = document.createElement('audio');
    audioEl.id = 'notificationSound';
    audioEl.src = 'assets/sounds/notification.mp3'; // Opcional: pon un sonido si lo tienes
    document.body.appendChild(audioEl);

    loadOrders();
    setInterval(loadOrders, 5000);
});