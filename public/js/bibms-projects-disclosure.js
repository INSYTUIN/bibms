(function () {
    'use strict';

    const projects = document.querySelector('[data-projects-disclosure]');
    if (!projects) return;

    const preference = 'bibms.portal.projects';
    const projectLink = '#barangay-projects';
    if (window.location.hash !== projectLink) {
        try {
            projects.open = window.localStorage.getItem(preference) !== 'closed';
        } catch {
            // The section still toggles when browser storage is disabled.
        }
    }

    projects.addEventListener('toggle', () => {
        try {
            window.localStorage.setItem(preference, projects.open ? 'open' : 'closed');
        } catch {
            // The browser could not save the preference.
        }
    });

    window.addEventListener('hashchange', () => {
        if (window.location.hash === projectLink) projects.open = true;
    });
}());
