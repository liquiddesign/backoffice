// Ikony ze serveru (Backoffice\Shell\Icons::all), jednou při prvním načtení.
const element = document.getElementById('bo-icons');

export const icons = element ? JSON.parse(element.textContent) : {};
