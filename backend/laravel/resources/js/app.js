import './bootstrap';
import { initDriverNavigation } from './driver-navigation';
import { initOperatorDashboard, initOperatorTopology } from './operator-panel';
import { initSystemSimulator } from './system-simulator';

document.addEventListener('DOMContentLoaded', () => {
    const driverRoot = document.querySelector('[data-driver-app]');
    if (driverRoot) {
        initDriverNavigation(driverRoot);
    }

    const opDashRoot = document.querySelector('[data-operator-dashboard]');
    if (opDashRoot) {
        initOperatorDashboard(opDashRoot);
    }

    const opTopoRoot = document.querySelector('[data-operator-topology]');
    if (opTopoRoot) {
        initOperatorTopology(opTopoRoot);
    }

    if (document.querySelector('[data-system-simulator]')) {
        initSystemSimulator();
    }
});
