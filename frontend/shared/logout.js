import { fetchAPI, ACCESS_TOKEN_KEY, clearProfileCached } from "./api.js";
import { toast } from "./toast.js";

export async function logout(){
    const response = await fetchAPI('/auth/logout',null,'POST');
    if(!response.ok){
        // Con el servidor caído no hay `data`: sin el `?.` esta línea lanzaba en vez de avisar.
        toast(null,'error',response.data?.msg || "Error al cerrar sesión.")
        return;
    }
    window.sessionStorage.removeItem(ACCESS_TOKEN_KEY);
    clearProfileCached()
    window.location.replace("/Auth/Login/login.html");
}