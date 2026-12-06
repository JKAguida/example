import "../jk-navigation/jk-navigation.js";
import { logout } from "../logout.js";

export class Header extends HTMLElement {
    constructor() {
        super();
    }

    connectedCallback() {
        this.replaceChildren();

        const header = window.document.createElement('header');
        const logoContainer = window.document.createElement('div');
        const navigation = window.document.createElement('jk-navigation');
        const homeLink = window.document.createElement('a');
        const homeLinkStrong = window.document.createElement('strong');
        const logoutBtn = window.document.createElement('button');

        header.classList.add('layout__header');
        logoContainer.classList.add('logo')

        homeLink.setAttribute('href','/Auth/Me/me.html');
        homeLink.innerText = "JK";
        homeLinkStrong.innerText = "App";
        homeLink.appendChild(homeLinkStrong);

        logoutBtn.type = 'button';
        logoutBtn.classList.add('btn', 'header__logout');
        logoutBtn.textContent = 'Cerrar sesión';
        logoutBtn.addEventListener('click', async () => {
            // Apagado mientras responde el servidor, para que un doble clic no mande dos peticiones.
            logoutBtn.disabled = true;
            await logout();
            // Solo se llega aquí si el logout falló: cuando sale bien, la página ya va camino al login.
            logoutBtn.disabled = false;
        });

        logoContainer.append(homeLink);
        header.appendChild(logoContainer);
        header.appendChild(navigation);
        header.appendChild(logoutBtn);

        this.appendChild(header);
    }
}


window.customElements.define('jk-header', Header);
