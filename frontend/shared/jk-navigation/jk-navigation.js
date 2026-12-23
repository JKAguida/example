export const PATHS_NAVIGATION = [
    {
        path:'/Training/Exercises/exercises.html',
        title:'Mis ejercicios',
    },
    {
        path:'/Training/Routines/routines.html',
        title:'Mis rutinas',
    },
    {
        path:'/Training/Stats/stats.html',
        title:'Estadísticas',
    },
    {
        path:'/Planning/Week/week.html',
        title:'Mi semana',
    },
    {
        path:'/Planning/Templates/templates.html',
        title:'Mis plantillas',
    },
    {
        path:'/Games/Sandbox/sandbox.html',
        title:'Juego (prueba)',
    }
]
export class Navigation extends HTMLElement {
    constructor(){
        super();
    }

    connectedCallback(){
        this.replaceChildren();

        const nav = window.document.createElement('nav');
        nav.classList.add('nav');

        PATHS_NAVIGATION.forEach(paths =>{
            const link = window.document.createElement('a');
            link.innerText = paths.title;
            link.setAttribute('href',paths.path);
            nav.appendChild(link);
        })

        this.appendChild(nav);
    }
}


window.customElements.define('jk-navigation',Navigation);