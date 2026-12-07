import "../jk-navigation/jk-navigation.js";
import { logout } from "../logout.js";

/** Une el botón de hamburguesa con el menú que abre (aria-controls apunta a este id). */
const MENU_ID = 'header-menu';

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
        const toggleBtn = window.document.createElement('button');
        const toggleIcon = window.document.createElement('span');
        const menu = window.document.createElement('div');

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

        // Menú de hamburguesa: en pantallas chicas la navegación y el botón de salir se pliegan.
        // El estado abierto/cerrado vive en un solo sitio, el atributo aria-expanded del botón:
        // lo lee app.css para mostrar el menú y lo leen los lectores de pantalla para anunciarlo.
        toggleBtn.type = 'button';
        toggleBtn.classList.add('header__toggle');
        toggleBtn.setAttribute('aria-controls', MENU_ID);
        toggleIcon.classList.add('header__toggle-icon');
        toggleBtn.appendChild(toggleIcon);

        menu.id = MENU_ID;
        menu.classList.add('header__menu');
        navigation.classList.add('header__nav');

        const isMenuOpen = () => toggleBtn.getAttribute('aria-expanded') === 'true';
        const setMenuOpen = (open) => {
            toggleBtn.setAttribute('aria-expanded', String(open));
            toggleBtn.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
        };
        setMenuOpen(false);

        toggleBtn.addEventListener('click', () => setMenuOpen(!isMenuOpen()));
        // Escape cierra el menú y devuelve el foco al botón, para quien navega con teclado.
        header.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && isMenuOpen()) {
                setMenuOpen(false);
                toggleBtn.focus();
            }
        });

        logoContainer.append(homeLink);
        menu.appendChild(navigation);
        menu.appendChild(logoutBtn);
        header.appendChild(logoContainer);
        header.appendChild(toggleBtn);
        header.appendChild(menu);

        this.appendChild(header);
    }
}


window.customElements.define('jk-header', Header);
