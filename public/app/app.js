const API_BASE = window.location.origin + '/api/v1';
const WS_URL = 'ws://' + window.location.hostname + ':8080';

let state = {
    token: sessionStorage.getItem('token'),
    user: JSON.parse(sessionStorage.getItem('user') || 'null'),
    productos: [],
    carrito: [],
    ws: null
};

function notify(msg, type = 'info') {
    const el = document.getElementById('live-toast');
    el.className = `alert alert-${type} shadow-sm`;
    el.textContent = msg;
    setTimeout(() => el.classList.add('d-none'), 6000);
}

async function api(path, options = {}) {
    const headers = { 'Content-Type': 'application/json', ...(options.headers || {}) };
    if (state.token) headers['Authorization'] = 'Bearer ' + state.token;
    const res = await fetch(API_BASE + path, { ...options, headers });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || `Error HTTP ${res.status}`);
    return data;
}

function connectWebSocket() {
    if (!state.token) return;
    const badge = document.getElementById('ws-status');
    state.ws = new WebSocket(`${WS_URL}?token=${encodeURIComponent(state.token)}`);

    state.ws.onopen = () => {
        badge.className = 'badge bg-success';
        badge.textContent = 'WS: En vivo';
    };
    state.ws.onclose = () => {
        badge.className = 'badge bg-danger';
        badge.textContent = 'WS: Desconectado';
    };
    state.ws.onmessage = (ev) => {
        const msg = JSON.parse(ev.data);
        if (msg.evento === 'StockActualizado') {
            const p = state.productos.find(x => Number(x.id) === Number(msg.payload.producto_id));
            if (p) {
                p.stock = msg.payload.stock;
                renderCatalogo();
                notify(`Stock actualizado en vivo: ${p.nombre} ahora tiene ${p.stock} uds.`, 'warning');
            }
        } else if (msg.evento === 'NuevaOrden') {
            notify(`Nueva orden pagada #${msg.payload.orden_id} ($${msg.payload.total})`, 'success');
            cargarPanelActual();
        } else if (msg.evento === 'EstadoOrdenActualizado') {
            notify(`Orden #${msg.payload.orden_id} paso a ${msg.payload.estado}`, 'info');
            cargarPanelActual();
        }
    };
}

function badgeColor(estado) {
    const map = {
        PENDIENTE_PAGO: 'secondary',
        PAGADO: 'primary',
        PAGO_FALLIDO: 'danger',
        EMPACADO: 'warning text-dark',
        ENVIADO: 'info text-dark',
        ENTREGADO: 'success',
        CANCELADO: 'dark'
    };
    return map[estado] || 'secondary';
}

function renderCatalogo() {
    const grid = document.getElementById('catalogo-grid');
    grid.innerHTML = '';
    state.productos.forEach(p => {
        const col = document.createElement('div');
        col.className = 'col-md-6';
        const card = document.createElement('div');
        card.className = 'card h-100 shadow-sm stock-flash';
        const body = document.createElement('div');
        body.className = 'card-body d-flex flex-column';

        const title = document.createElement('h6');
        title.textContent = p.nombre;
        const meta = document.createElement('p');
        meta.className = 'small text-muted mb-2';
        meta.textContent = `${p.tienda_nombre} · ${p.categoria_nombre}`;
        const price = document.createElement('div');
        price.className = 'fw-bold mb-2';
        price.textContent = `$${Number(p.precio).toFixed(2)} — Stock: ${p.stock}`;
        const btn = document.createElement('button');
        btn.className = 'btn btn-sm btn-outline-primary mt-auto';
        btn.textContent = p.stock > 0 ? 'Agregar al carrito' : 'Agotado';
        btn.disabled = p.stock <= 0;
        btn.onclick = () => agregarCarrito(p);

        body.append(title, meta, price, btn);
        card.appendChild(body);
        col.appendChild(card);
        grid.appendChild(col);
    });
}

function agregarCarrito(prod) {
    const item = state.carrito.find(i => i.producto_id === Number(prod.id));
    if (item) item.cantidad += 1;
    else state.carrito.push({ producto_id: Number(prod.id), nombre: prod.nombre, precio: Number(prod.precio), cantidad: 1 });
    renderCarrito();
}

function renderCarrito() {
    const ul = document.getElementById('carrito-lista');
    ul.innerHTML = '';
    let total = 0;
    state.carrito.forEach(i => {
        total += i.precio * i.cantidad;
        const li = document.createElement('li');
        li.className = 'list-group-item d-flex justify-content-between px-0 small';
        li.textContent = `${i.nombre} x${i.cantidad} ($${(i.precio * i.cantidad).toFixed(2)})`;
        ul.appendChild(li);
    });
    document.getElementById('carrito-total').textContent = `$${total.toFixed(2)}`;
}

async function cambiarEstado(ordenId, nuevoEstado) {
    try {
        await api(`/ordenes/${ordenId}/estado`, {
            method: 'PATCH',
            body: JSON.stringify({ estado: nuevoEstado })
        });
        notify(`Orden #${ordenId} actualizada a ${nuevoEstado}`, 'success');
        cargarPanelActual();
    } catch (err) {
        notify(err.message, 'danger');
    }
}

async function cargarPanelActual() {
    if (!state.user) return;
    const rol = state.user.rol;

    if (rol === 'comprador') {
        const [{ data }, { direcciones }, { ordenes }] = await Promise.all([
            api('/productos?page=1&limit=20'),
            api('/direcciones'),
            api('/ordenes')
        ]);
        state.productos = data;
        renderCatalogo();

        const sel = document.getElementById('select-direccion');
        sel.innerHTML = '';
        direcciones.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = `${d.etiqueta}: ${d.calle}`;
            sel.appendChild(opt);
        });

        const cont = document.getElementById('comprador-ordenes');
        cont.innerHTML = '';
        ordenes.forEach(o => {
            const div = document.createElement('div');
            div.className = 'border-bottom py-2 d-flex justify-content-between align-items-center';
            const left = document.createElement('span');
            left.textContent = `Orden #${o.id} ($${Number(o.total).toFixed(2)})`;
            const b = document.createElement('span');
            b.className = `badge bg-${badgeColor(o.estado)} estado-badge`;
            b.textContent = o.estado;
            div.append(left, b);
            cont.appendChild(div);
        });
    } else if (rol === 'vendedor') {
        const { ordenes } = await api('/ordenes');
        const tbody = document.getElementById('vendedor-ordenes-body');
        tbody.innerHTML = '';
        ordenes.forEach(o => {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td>#${o.id}</td><td></td><td>$${Number(o.total).toFixed(2)}</td><td><span class="badge bg-${badgeColor(o.estado)}">${o.estado}</span></td><td></td>`;
            tr.children[1].textContent = o.comprador_nombre;
            if (o.estado === 'PAGADO') {
                const btn = document.createElement('button');
                btn.className = 'btn btn-sm btn-warning';
                btn.textContent = 'Marcar EMPACADO';
                btn.onclick = () => cambiarEstado(o.id, 'EMPACADO');
                tr.children[4].appendChild(btn);
            }
            tbody.appendChild(tr);
        });
    } else if (rol === 'mensajero') {
        const { ordenes } = await api('/ordenes');
        const tbody = document.getElementById('mensajero-ordenes-body');
        tbody.innerHTML = '';
        ordenes.forEach(o => {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td>#${o.id}</td><td></td><td></td><td><span class="badge bg-${badgeColor(o.estado)}">${o.estado}</span></td><td></td>`;
            tr.children[1].textContent = o.tienda_nombre;
            tr.children[2].textContent = o.comprador_nombre;
            if (o.estado === 'EMPACADO') {
                const btn = document.createElement('button');
                btn.className = 'btn btn-sm btn-info';
                btn.textContent = 'Marcar ENVIADO';
                btn.onclick = () => cambiarEstado(o.id, 'ENVIADO');
                tr.children[4].appendChild(btn);
            } else if (o.estado === 'ENVIADO') {
                const btn = document.createElement('button');
                btn.className = 'btn btn-sm btn-success';
                btn.textContent = 'Marcar ENTREGADO';
                btn.onclick = () => cambiarEstado(o.id, 'ENTREGADO');
                tr.children[4].appendChild(btn);
            }
            tbody.appendChild(tr);
        });
    } else if (rol === 'admin') {
        const [{ webhooks }, { ordenes }] = await Promise.all([
            api('/admin/webhooks'),
            api('/admin/ordenes')
        ]);
        const wb = document.getElementById('admin-webhooks-body');
        wb.innerHTML = '';
        webhooks.forEach(w => {
            const tr = document.createElement('tr');
            [w.evento_id, w.tipo_evento, Number(w.firma_valida) ? 'SI' : 'NO', w.estado_http, w.recibido_en].forEach(v => {
                const td = document.createElement('td');
                td.textContent = String(v);
                tr.appendChild(td);
            });
            wb.appendChild(tr);
        });
        const ob = document.getElementById('admin-ordenes-body');
        ob.innerHTML = '';
        ordenes.forEach(o => {
            const tr = document.createElement('tr');
            [`#${o.id}`, o.tienda_nombre, o.comprador_nombre, `$${Number(o.total).toFixed(2)}`, o.estado].forEach(v => {
                const td = document.createElement('td');
                td.textContent = String(v);
                tr.appendChild(td);
            });
            ob.appendChild(tr);
        });
    }
}

function mostrarUI() {
    ['auth-section', 'panel-comprador', 'panel-vendedor', 'panel-mensajero', 'panel-admin'].forEach(id => {
        document.getElementById(id).classList.add('d-none');
    });
    if (!state.user) {
        document.getElementById('auth-section').classList.remove('d-none');
        document.getElementById('user-badge').classList.add('d-none');
        document.getElementById('btn-logout').classList.add('d-none');
        return;
    }
    document.getElementById('user-badge').textContent = `${state.user.nombre} (${state.user.rol})`;
    document.getElementById('user-badge').classList.remove('d-none');
    document.getElementById('btn-logout').classList.remove('d-none');
    document.getElementById(`panel-${state.user.rol}`).classList.remove('d-none');
    connectWebSocket();
    cargarPanelActual();
}

document.getElementById('login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
        const res = await api('/auth/login', {
            method: 'POST',
            body: JSON.stringify({
                email: document.getElementById('login-email').value,
                password: document.getElementById('login-pass').value
            })
        });
        state.token = res.access_token;
        state.user = res.usuario;
        sessionStorage.setItem('token', state.token);
        sessionStorage.setItem('user', JSON.stringify(state.user));
        mostrarUI();
    } catch (err) {
        notify(err.message, 'danger');
    }
});

document.querySelectorAll('.quick-login').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('login-email').value = btn.dataset.email;
        document.getElementById('login-pass').value = 'password';
    });
});

document.getElementById('btn-logout').addEventListener('click', () => {
    sessionStorage.clear();
    if (state.ws) state.ws.close();
    state.token = null;
    state.user = null;
    mostrarUI();
});

document.getElementById('btn-crear-orden').addEventListener('click', async () => {
    if (state.carrito.length === 0) return notify('Agrega al menos un producto al carrito', 'warning');
    try {
        const res = await api('/ordenes', {
            method: 'POST',
            body: JSON.stringify({
                direccion_id: Number(document.getElementById('select-direccion').value),
                items: state.carrito.map(i => ({ producto_id: i.producto_id, cantidad: i.cantidad }))
            })
        });
        state.carrito = [];
        renderCarrito();
        notify(`Orden #${res.orden_id} creada ($${res.total}). Ejecuta: php tools/simular_pago.php --orden=${res.orden_id} --accion=aprobar`, 'success');
        cargarPanelActual();
    } catch (err) {
        notify(err.message, 'danger');
    }
});

document.getElementById('btn-recargar-vendedor')?.addEventListener('click', cargarPanelActual);

mostrarUI();