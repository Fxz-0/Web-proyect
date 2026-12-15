
document.addEventListener('DOMContentLoaded', () => {

    const API = window.SIG_API_URL;

    // Obtener información de la API
    async function apiGet(endpoint) {
        const response = await fetch(`${API}/${endpoint}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json'
            }
        });

        const result = await response.json();

        if (!response.ok || result.success === false) {
            throw new Error(result.message || 'Error al consultar la API');
        }

        return result.data;
    }

    // Obtener cantidad de registros
    function getCount(data) {
        if (Array.isArray(data)) {
            return data.length;
        }

        if (data && Array.isArray(data.items)) {
            return data.items.length;
        }

        if (data && Array.isArray(data.records)) {
            return data.records.length;
        }

        if (data && typeof data.total === 'number') {
            return data.total;
        }

        return null;
    }

    async function loadCounter(endpoint, elementId) {
        const element = document.getElementById(elementId);

        try {
            const data = await apiGet(endpoint);
            const count = getCount(data);

            element.textContent = count !== null
                ? count.toLocaleString('es-PE')
                : 'N/D';

        } catch (error) {
            console.error(`Error en ${endpoint}:`, error);
            element.textContent = '--';
        }
    }

    // Comprobar conexión con SQL Server
    async function checkHealth() {
        const indicator = document.getElementById('apiStatus');
        const restState = document.getElementById('restState');
        const dbState = document.getElementById('dbState');

        try {
            const data = await apiGet('health');

            indicator.innerHTML = `
                <span class="status-dot"></span>
                <span>API conectada</span>
            `;

            restState.textContent = 'Conectada';
            dbState.textContent = data.db || 'Conectada';

        } catch (error) {
            console.error('Error de conexión:', error);

            indicator.innerHTML = `
                <span style="color:#ff6b6b">● API desconectada</span>
            `;

            restState.textContent = 'Desconectada';
            dbState.textContent = 'Sin verificar';
        }
    }

    // Cargar estadísticas
    async function loadDashboard() {
        await Promise.all([
            loadCounter('usuarios', 'totalUsuarios'),
            loadCounter('jugadores', 'totalJugadores'),
            loadCounter('inventarios', 'totalInventarios'),
            loadCounter('items', 'totalItems'),
            checkHealth()
        ]);
    }

    loadDashboard();

    // Menú lateral en dispositivos móviles
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');

    menuToggle.addEventListener('click', () => {
        sidebar.classList.toggle('show');
    });

});