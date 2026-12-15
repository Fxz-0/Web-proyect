
const form = document.getElementById('registerForm');
const message = document.getElementById('registerMessage');

form.addEventListener('submit', (event) => {
    event.preventDefault();

    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirmPassword').value;

    message.hidden = false;
    message.className = 'register-message';

    if (password.length < 8) {
        message.textContent = 'La contraseña debe tener al menos 8 caracteres.';
        message.classList.add('error');
        return;
    }

    if (password !== confirmPassword) {
        message.textContent = 'Las contraseñas no coinciden.';
        message.classList.add('error');
        return;
    }

    message.textContent = 'Validación correcta. Falta conectar el registro con la API.';
    message.classList.add('success');
});