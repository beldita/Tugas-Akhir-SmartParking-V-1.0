import './bootstrap';

const driver = document.querySelector('[data-driver-token]');
if (driver) {
    window.Echo.channel(`parking.session.${driver.dataset.driverToken}`)
        .listen('.parking.route.updated', () => window.location.reload());
}

const operator = document.querySelector('[data-operator-dashboard]');
if (operator) {
    window.Echo.private('parking.operator')
        .listen('.parking.state.updated', () => window.location.reload());
}
