/* =====================================================================
   Control y Gestión de Plazas · Prototipo v1.4
   Interfaz en HTML + JavaScript puro. Todos los datos vienen de api/*.php
   Organización: 1 Utilidades · 2 Menú y permisos · 3 Pantallas · 4 Arranque
   ===================================================================== */

/* ---------- 1. UTILIDADES ---------- */
let S = null;                                   // sesión actual: {nombre, rol, ini}
const $ = (selector) => document.querySelector(selector);
const RH = "Recursos Humanos", ADMIN = "Administrador del sistema";
const CODIGOS = { "10": "Base", "95": "Provisional", "20": "Temporal" };   // código de movimiento

// Llama a la API. Sin "datos" hace una consulta (GET); con "datos" envía un POST en JSON.
async function api(url, datos) {
  const opciones = { credentials: "same-origin" };
  if (datos !== undefined) {
    opciones.method = "POST";
    opciones.headers = { "Content-Type": "application/json" };
    opciones.body = JSON.stringify(datos);
  }
  const respuesta = await fetch("api/" + url, opciones);
  const json = await respuesta.json().catch(() => ({ error: "Respuesta inválida del servidor" }));
  if (respuesta.status === 401) location.replace("index.php");   // sesión vencida o inexistente
  if (!respuesta.ok) throw new Error(json.error || respuesta.status);
  return json;
}

const dinero = (n) => "$" + Number(n).toLocaleString("es-MX", { minimumFractionDigits: 2 });
// Fecha de hoy en hora LOCAL (con toISOString saldría el día siguiente por la tarde-noche)
const hoy = () => { const d = new Date(); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
// Aviso breve de éxito o error (esquina inferior derecha)
function aviso(texto, tipo = "ok") {
  let caja = document.getElementById("toasts");
  if (!caja) { caja = document.createElement("div"); caja.id = "toasts"; document.body.appendChild(caja); }
  const t = document.createElement("div");
  t.className = "toast " + tipo;
  t.textContent = (tipo === "ok" ? "✓ " : "✖ ") + texto;
  caja.appendChild(t);
  setTimeout(() => t.classList.add("sale"), 3300);
  setTimeout(() => t.remove(), 3800);
}
// Fecha de hoy + n años (formato AAAA-MM-DD), para los límites de los campos de fecha
const anioMasHoy = (n) => { const d = new Date(hoy() + "T00:00:00"); d.setFullYear(d.getFullYear() + n); return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const opciones = (lista, elegido) => lista.map((x) => `<option${x === elegido ? " selected" : ""}>${x}</option>`).join("");
// Las descripciones del tabulador vienen TODAS EN MAYÚSCULAS. Se muestran con mayúscula solo al inicio; siglas (E.S.), letras de nivel ("A") y números se respetan.
const MINUSCULAS = ["de", "del", "la", "las", "los", "en", "y", "e"];
const oracion = (texto = "") => {
  const s = String(texto).split(" ").map((p) => {
    const limpia = p.replace(/[()"]/g, "");
    if (/["0-9.\/]/.test(p) || p.startsWith("(") || (limpia.length <= 2 && !MINUSCULAS.includes(limpia.toLowerCase()))) return p;
    return p.toLowerCase();
  }).join(" ");
  return s.charAt(0).toUpperCase() + s.slice(1);
};
const vacio = (columnas, texto) => `<tr><td colspan="${columnas}">${texto}</td></tr>`;

// Texto que ve el usuario para cada estatus (la clase CSS usa el valor sin acentos)
const ETIQUETAS = { Revision: "En revisión", Cancelada: "Baja", PENDIENTE: "Pendiente", ACTIVA: "Activa", RECHAZADA: "Rechazada", INACTIVA: "Inactiva", BLOQUEADA: "Bloqueada", BAJA: "Baja" };
// Convierte el estatus que llega de la base de datos en el nombre de la clase CSS
const CLASES = { "En revisión": "Revision", EN_REVISION: "Revision", VIGENTE: "Vigente", INACTIVO: "Inactivo", ASIGNADO: "Ocupada", SIN_ASIGNAR: "Vacante" };
const normaliza = (estatus) => CLASES[estatus] || estatus;
const etiqueta = (estatus) => `<span class="b ${estatus}">${ETIQUETAS[estatus] || estatus}</span>`;

const mostrarError = (e) => { $("#main").innerHTML = `<h1>No se pudo cargar</h1><p class="err">${e.message}</p>`; };
const pendiente = (titulo, texto) => { $("#main").innerHTML = `<h1>${titulo}</h1><p class="sub">${texto}</p>`; };

// ----- Validación de formularios -----
// Patrones HTML de los campos (el servidor vuelve a validar todo; esto evita enviar datos incorrectos)
const PATRON = {
  usuario: "[a-z0-9._\\-]{4,20}", nombre: "[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .\\-]{2,60}", titulo: "[A-Za-zÁÉÍÓÚáéíóú.]{2,15}",
  password: "(?=.*[A-Za-z])(?=.*[0-9]).{8,72}", rfc: "[A-Za-zÑñ&]{4}[0-9]{6}[A-Za-z0-9]{3}",
  curp: "[A-Za-z]{4}[0-9]{6}[HhMmXx][A-Za-z]{2}[A-Za-z]{3}[A-Za-z0-9][0-9]", expediente: "[A-Za-z0-9\\-]{1,12}",
  dictamen: "[A-Za-z0-9][A-Za-z0-9\\/\\-]{2,29}", folio: "[A-Za-z0-9\\-]{1,20}",
};
const TEXTO_PASSWORD = "De 8 a 72 caracteres, con al menos una letra y un número";
// Revisa las reglas de todos los campos de un contenedor; si uno falla, muestra su aviso y devuelve false
function valido(selector) {
  for (const campo of $(selector).querySelectorAll("input, select")) {
    if (!campo.checkValidity()) { campo.reportValidity(); return false; }
  }
  return true;
}
// Nombres: sin espacios de más y con mayúscula inicial ("maría de la cruz" -> "María de la Cruz")
function normalizaNombre(s) {
  return s.replace(/\s+/g, " ").trim().toLowerCase().replace(/(^|[\s'-])(\p{L})/gu, (m, a, b) => a + b.toUpperCase())
          .replace(/ (De|Del|La|Las|Los|Y)(?= )/g, (m) => m.toLowerCase());
}

/* ---------- 2. MENÚ Y PERMISOS ---------- */
// Menú lateral: [ruta, texto]. "Usuarios" y "Ajustes" están en el menú de la esquina superior.
const MENU = [
  ["inicio", "Inicio"], ["inventario", "Inventario de Plazas"], ["asignar", "Asignar plaza"],
  ["convocatorias", "Convocatorias"], ["evaluaciones", "Evaluaciones (Comisión)"],
  ["tabuladores", "Tabuladores salariales"], ["personal", "Gestión de personal"], ["sfp", "Dictámenes SFP"], ["importar", "Importar datos"],
];
const DESCRIPCION_MENU = {
  inicio: "Panel con el resumen de plazas y su estatus", inventario: "Cuántas plazas existen y cuántas están libres, por clave, horas y código",
  asignar: "Asigna una plaza libre a una persona", convocatorias: "Convocatorias para ocupar plazas libres", evaluaciones: "Evaluación de candidatos (próximamente)",
  tabuladores: "Sueldos por categoría, zona y año", personal: "Registro y bajas del personal docente y no docente",
  sfp: "Dictámenes emitidos por la Secretaría de la Función Pública", importar: "Carga masiva de plazas, personal y usuarios desde un archivo CSV",
};
// Pantallas que puede abrir cada rol ("*" = todas). El servidor valida de nuevo cada acción.
const PERMISOS = {
  [RH]: "*", [ADMIN]: "*",
};
function permitido(ruta) {
  if (ruta === "convocatoria" || ruta === "convocatoriaeditar") ruta = "convocatorias";   // la ficha de una convocatoria usa el permiso de la lista
  if (ruta === "usuarios") return S.rol === ADMIN;                 // solo el administrador
  if (ruta === "ajustes") return [RH, ADMIN].includes(S.rol);
  if (ruta === "inicio" || ruta === "perfil") return true;         // todos
  const p = PERMISOS[S.rol];
  return p === "*" || (p || []).includes(ruta);
}
const rutaActual = () => (location.hash.replace("#/", "") || "inicio").split("?")[0];
const parametro = (nombre) => new URLSearchParams(location.hash.split("?")[1] || "").get(nombre);

// Botón «Regresar»: lleva a la pantalla anterior lógica (la que contiene a la actual). El Inicio no lo necesita.
const PADRES = {
  inventario: "inicio", asignar: "inicio", plaza: "inventario", convocatorias: "inicio", convocatoria: "convocatorias", convocatorianueva: "convocatorias",
  evaluaciones: "inicio", tabuladores: "inicio", tabuladoreditar: "tabuladores", personal: "inicio", personalnuevo: "personal", personaleditar: "personal",
  sfp: "inicio", importar: "inicio", usuarios: "inicio", ajustes: "inicio", perfil: "inicio",
};
function pintarRegreso(ruta) {
  const padre = ruta === "convocatoriaeditar" ? "convocatoria?id=" + parametro("id") : PADRES[ruta];
  $("#regreso").innerHTML = padre ? `<a href="#/${padre}" class="btn sec">← Regresar</a>` : "";
}

function pintarMenuLateral() {
  const actual = rutaActual();
  $("#side").innerHTML = `<div class="brand">Tecnológico<br><small>GESTIÓN INSTITUCIONAL</small></div>` +
    MENU.map(([ruta, texto]) => {
      const bloqueada = !permitido(ruta);
      return `<a href="#/${ruta}" title="${DESCRIPCION_MENU[ruta] || texto}" class="${actual === ruta ? "on" : ""} ${bloqueada ? "lock" : ""}">${texto}${bloqueada ? "<span>🔒</span>" : ""}</a>`;
    }).join("") +
    `<div class="bot"><a href="#" id="salir">⟵ Cerrar sesión</a><br>Sistema de Plazas · v2.6</div>`;
}

// Esquina superior derecha: campana, nombre, rol y menú (Mi usuario, Usuarios, Ajustes, Cerrar sesión)
function pintarUsuario() {
  $("#user").innerHTML = `<div class="menu-user">
      <span id="campana" class="campana" title="Avisos">🔔 <span id="nAvisos">0</span></span>
      <button class="avatar" id="btnUsuario"><span class="ini">${S.ini}</span><span><b>${S.nombre}</b><small>Rol: ${S.rol}</small></span> ▾</button>
      <div class="dd" id="ddUsuario">
        <a href="#/perfil">Mi usuario</a>
        ${permitido("usuarios") ? '<a href="#/usuarios">Usuarios</a>' : ""}
        ${permitido("ajustes") ? '<a href="#/ajustes">Ajustes</a>' : ""}
        <a href="#" id="salir2">Cerrar sesión</a>
      </div></div>`;
  $("#btnUsuario").onclick = (e) => { e.stopPropagation(); $("#ddUsuario").classList.toggle("on"); };
  api("notificaciones.php").then((n) => {
    $("#nAvisos").textContent = n.pendientes;
    $("#campana").title = n.ultimas.map((x) => x.mensaje).join(" | ") || "Sin avisos";
    $("#campana").onclick = () => {
      if (!n.pendientes) return alert("No tienes avisos nuevos.");
      alert(n.ultimas.map((x) => x.mensaje).join("\n\n"));
      api("notificaciones.php", {}).then(() => { $("#nAvisos").textContent = 0; });
    };
  }).catch(() => {});
}

/* ---------- 3. PANTALLAS ---------- */

// ----- Inicio e Inventario (comparten la misma pantalla) -----
const seleccion = new Set();   // claves marcadas para operaciones en masa
let plazas = [], pagina = 1, filtro = { texto: "", grupo: "", estatus: "" }, busquedaGlobal = "";

async function vInventario(titulo, subtitulo) {
  const [lista, resumen] = await Promise.all([api("plazas.php"), api("resumen.php")]);
  plazas = lista.map((p) => ({ ...p, estatus: normaliza(p.estatus) }));
  pagina = 1;
  seleccion.clear();
  filtro = { texto: busquedaGlobal, grupo: "", estatus: "" };
  busquedaGlobal = "";
  const puedeEditar = [RH, ADMIN].includes(S.rol);

  $("#main").innerHTML = `
    <div class="head"><div><h1>${titulo}</h1><p class="sub">${subtitulo}</p></div>
      ${puedeEditar ? `<div><button class="btn" title="Asigna una plaza libre a una persona" onclick="location.hash='#/asignar'">Asignar plaza</button></div>` : ""}</div>
    <div class="kpis">
      <div class="kpi" title="Todas las plazas registradas, sin contar las dadas de baja"><span>Total de Plazas</span><b>${resumen.total_plazas}</b><span>Registro institucional</span></div>
      <div class="kpi" title="Plazas en estatus Libre: se pueden asignar o enviar a convocatoria"><span>Plazas Disponibles</span><b>${resumen.plazas_libres}</b><span>Disponibles para asignación</span></div>
      <div class="kpi" title="Plazas que ya tienen un titular asignado"><span>Plazas Ocupadas</span><b>${resumen.plazas_ocupadas}</b><span>Con titular asignado</span></div>
      <div class="kpi" title="Convocatorias publicadas o en dictaminación"><span>Convocatorias Activas</span><b>${resumen.convocatorias_activas}</b><span>Procesos de selección abiertos</span></div></div>
    <div class="tools">
      <input id="fTexto" placeholder="Buscar por clave o titular" title="Escribe parte de la clave presupuestal o del nombre del titular" value="${filtro.texto}">
      <select id="fGrupo"><option value="">Todos los tipos</option><option>Docente</option><option>No Docente</option></select>
      </div>
    <div class="tools"><b>Estatus:</b>${[["", "Todos"], ["Ocupada", "Ocupada"], ["Libre", "Libre"], ["Licencia", "Licencia"], ["Revision", "En revisión"], ["Cancelada", "Baja"]].map(([v, txt], i) =>
      `<label class="radio" title="${v === "Cancelada" ? "Plazas dadas de baja: desde aquí puedes restaurarlas o eliminarlas definitivamente" : "Mostrar solo las plazas con estatus " + txt}"><input type="radio" name="fEstatus" value="${v}"${i === 0 ? " checked" : ""}> ${txt}</label>`).join("")}</div>
    <div id="barra"></div><table id="tabla" class="dark"></table><div class="pag" id="paginas"></div>`;

  $("#fTexto").oninput = (e) => { filtro.texto = e.target.value.toLowerCase(); pagina = 1; pintarTablaPlazas(puedeEditar); };
  $("#fGrupo").onchange = (e) => { filtro.grupo = e.target.value; pagina = 1; pintarTablaPlazas(puedeEditar); };
  document.querySelectorAll('input[name="fEstatus"]').forEach((r) => { r.onchange = (e) => { filtro.estatus = e.target.value; pagina = 1; pintarTablaPlazas(puedeEditar); }; });
  $("#paginas").onclick = (e) => { if (e.target.dataset.p) { pagina = +e.target.dataset.p; pintarTablaPlazas(puedeEditar); } };
  $("#tabla").onclick = accionPlaza;
  filtro.texto = filtro.texto.toLowerCase();
  pintarTablaPlazas(puedeEditar);
}

function pintarTablaPlazas(puedeEditar) {
  const lista = plazas.filter((p) =>
    (p.clave + (p.titular || "")).toLowerCase().includes(filtro.texto) &&
    (!filtro.grupo || p.grupo === filtro.grupo) &&
    (filtro.estatus ? p.estatus === filtro.estatus : p.estatus !== "Cancelada"));   // las bajas solo se ven al filtrar por «Baja»
  const porPagina = 7, totalPaginas = Math.max(1, Math.ceil(lista.length / porPagina));
  pagina = Math.min(pagina, totalPaginas);
  const visibles = lista.slice((pagina - 1) * porPagina, pagina * porPagina);

  const filas = visibles.map((p) => `<tr>${puedeEditar ? `<td><input type="checkbox" class="selPlaza" data-clave="${p.clave}"${seleccion.has(p.clave) ? " checked" : ""}></td>` : ""}
      <td><b>${p.clave}</b><small>${p.grupo}</small></td><td>${p.horas}</td>
      <td>${p.titular || "<span class='mut'>Sin titular asignado</span>"}<small>${p.depto || ""}</small></td>
      <td>${p.cod} · ${CODIGOS[p.cod] || ""}</td><td>${p.sueldo ? dinero(p.sueldo) : "—"}</td><td>${etiqueta(p.estatus)}</td>
      <td class="acc">${!puedeEditar ? "" : p.estatus === "Cancelada"
        ? `<button type="button" class="ba restaurar" data-restaurar="${p.clave}" title="Devuelve la plaza al inventario como Libre, para poder asignarla de nuevo">Restaurar</button><button type="button" class="ba eliminar" data-eliminar="${p.clave}" title="Borra la plaza y su historial para siempre. No se puede deshacer">Eliminar definitivamente</button>`
        : `<button type="button" class="ba baja" data-baja="${p.clave}" data-ocupada="${p.titular ? 1 : 0}" title="Retira la plaza del inventario activo (pide el motivo). Podrás restaurarla desde el filtro «Baja»">Dar de baja</button>`}</td></tr>`).join("");

  $("#tabla").innerHTML = `<thead><tr>${puedeEditar ? '<th><input type="checkbox" id="selTodas" title="Seleccionar todas las plazas de la lista"></th>' : ""}<th title="Clave presupuestal de la plaza">Clave</th><th title="Horas semanales de la plaza">Horas</th><th>Titular actual</th><th title="10 = Base, 95 = Provisional, 20 = Temporal">Código de movimiento</th><th title="Sueldo mensual según el tabulador vigente">Sueldo mensual</th><th title="Situación actual de la plaza">Estatus</th><th>Acciones</th></tr></thead>
    <tbody>${filas || vacio(8, "No hay plazas registradas. Usa «Registrar Nueva Plaza» o «Importar datos».")}</tbody>`;
  const botones = Array.from({ length: totalPaginas }, (_, i) => `<button class="${i + 1 === pagina ? "on" : ""}" data-p="${i + 1}">${i + 1}</button>`).join("");
  $("#paginas").innerHTML = `<span>Mostrando ${lista.length ? (pagina - 1) * porPagina + 1 : 0}–${Math.min(pagina * porPagina, lista.length)} de ${lista.length} plazas</span><span>${botones}</span>`;
  pintarBarra(lista, puedeEditar);
}

// Casillas de selección y barra de acciones en masa (la selección abarca todas las plazas filtradas, no solo la página)
function pintarBarra(lista, puedeEditar) {
  if (!puedeEditar) return;
  const todas = $("#selTodas");
  const actualizar = () => {
    if (todas) todas.checked = lista.length > 0 && lista.every((p) => seleccion.has(p.clave));
    $("#barra").innerHTML = seleccion.size ? `<div class="barra"><span><b>${seleccion.size}</b> plaza(s) seleccionada(s)</span>
      ${filtro.estatus === "Cancelada" ? `<button type="button" class="ba restaurar" data-op="restaurar" title="Devuelve las plazas seleccionadas al inventario como Libres">Restaurar</button>` : `<button type="button" class="ba baja" data-op="baja" title="Retira las plazas seleccionadas del inventario activo">Dar de baja</button>`}
      <button type="button" class="ba eliminar" data-op="eliminar" title="Borra para siempre las plazas seleccionadas (deben estar dadas de baja)">Eliminar definitivamente</button>
      <button type="button" class="ba eliminar" data-op="baja_y_eliminar" title="Da de baja y borra para siempre las plazas seleccionadas">Dar de baja y eliminar</button>
      <a href="#" class="lnk azul" data-op="limpiar">Quitar selección</a></div>` : "";
  };
  if (todas) todas.onchange = () => { lista.forEach((p) => (todas.checked ? seleccion.add(p.clave) : seleccion.delete(p.clave))); pintarTablaPlazas(true); };
  document.querySelectorAll(".selPlaza").forEach((c) => { c.onchange = () => { c.checked ? seleccion.add(c.dataset.clave) : seleccion.delete(c.dataset.clave); actualizar(); }; });
  $("#barra").onclick = accionMasiva;
  actualizar();
}

// Aplica la operación elegida a todas las plazas seleccionadas
async function accionMasiva(e) {
  const op = e.target.dataset.op;
  if (!op) return;
  e.preventDefault();
  if (op === "limpiar") { seleccion.clear(); pintarTablaPlazas(true); return; }
  const claves = [...seleccion];
  let motivo = "";
  if (op !== "eliminar" && op !== "restaurar") {
    motivo = prompt(`Motivo de la baja de ${claves.length} plaza(s):`);
    if (!motivo || !motivo.trim()) return;
  }
  const texto = { baja: "dar de baja", restaurar: "restaurar", eliminar: "eliminar definitivamente", baja_y_eliminar: "dar de baja y ELIMINAR definitivamente" }[op];
  if (!confirm(`¿Seguro que quieres ${texto} ${claves.length} plaza(s)?${op === "restaurar" ? "\nQuedarán libres y podrás asignarlas de nuevo." : op !== "baja" ? "\nSe borrará también su historial y no se puede deshacer." : ""}`)) return;
  try {
    const r = await api("plazas.php", { accion: "masiva", operacion: op, claves, motivo });
    if (r.errores.length) alert(`Se procesaron ${r.hechas} plaza(s).\n\nNo se pudieron procesar:\n` + r.errores.join("\n"));
    else aviso(`Listo: ${r.hechas} plaza(s) ${op === "restaurar" ? "restauradas (ya están libres)" : "procesadas"}.`);
    router();
  } catch (err) { alert(err.message); }
}

// Clic en «Dar de baja» (pide el motivo), «Restaurar» (la plaza vuelve a quedar libre) o «Eliminar definitivamente» (solo plazas ya dadas de baja)
async function accionPlaza(e) {
  const boton = e.target.closest("button[data-baja], button[data-eliminar], button[data-restaurar]");
  if (!boton) return;
  const baja = boton.dataset.baja, eliminar = boton.dataset.eliminar, restaurar = boton.dataset.restaurar;
  e.preventDefault();
  try {
    if (baja) {
      const aviso1 = boton.dataset.ocupada === "1" ? "\n\nLa plaza tiene titular: su asignación se finalizará." : "";
      const motivo = prompt(`Motivo de la baja de la plaza ${baja}:${aviso1}`);
      if (!motivo || !motivo.trim()) return;
      await api("plazas.php", { accion: "baja", clave: baja, motivo });
      aviso(`Plaza ${baja} dada de baja. Puedes restaurarla desde el filtro «Baja».`);
    } else if (restaurar) {
      if (!confirm(`¿Restaurar la plaza ${restaurar}?\nVolverá al inventario como Libre y podrás asignarla de nuevo.`)) return;
      await api("plazas.php", { accion: "restaurar", clave: restaurar });
      aviso(`Plaza ${restaurar} restaurada: ya está libre y se puede asignar.`);
    } else {
      if (!confirm(`¿Eliminar definitivamente la plaza ${eliminar}?\nSe borrará también su historial y no se puede deshacer.`)) return;
      await api("plazas.php", { accion: "eliminar", clave: eliminar });
      aviso(`Plaza ${eliminar} eliminada definitivamente.`);
    }
    router();
  } catch (err) { alert(err.message); }
}

const GRUPOS = { "Docente": ["Docente"], "No Docente": ["Administrativo", "Servicios", "Especialista"] };

async function vPlazaNueva() {
  const categorias = await api("catalogos.php?t=categorias");
  const grupo = (g) => `<optgroup label="${g}">` + categorias.filter((c) => c.grupo === g).map((c) => `<option value="${c.clave}">${c.clave} · ${oracion(c.descripcion)}${+c.horas_fijas ? " · " + c.horas_fijas + " h" : ""}</option>`).join("") + `</optgroup>`;
  $("#main").innerHTML = `<h1>Registro de plazas</h1><p class="sub">Elige la categoría del tabulador. La clave presupuestal se genera sola (ej. E3519-001).</p>
    <div class="form"><div class="card" id="formPlaza"><h3>Registro de plazas</h3>
      <div class="fg"><label>Categoría (tabulador)</label><select id="categoria" required>${grupo("Docente")}${grupo("No Docente")}</select></div>
      <div class="row2"><div class="fg"><label>Horas por plaza (1 a 40)</label><input id="horas" type="number" min="1" max="40" step="1" required><small class="mut" id="avisoHoras"></small></div>
        <div class="fg"><label>Cantidad de plazas (1 a 50)</label><input id="cantidad" type="number" min="1" max="50" step="1" value="1" required></div></div>
      <div class="row2"><div class="fg"><label>Tipo de plaza</label><select id="grupoLaboral" required></select></div>
        <div class="fg"><label>Código de movimiento</label><select id="codigo" required>${Object.entries(CODIGOS).map(([k, v]) => `<option value="${k}">${k} · ${v}</option>`).join("")}</select></div></div>
      <div class="err" id="error"></div>
      <p><button class="btn sec" onclick="history.back()">Cancelar</button> <button class="btn" id="guardar" title="Guarda la información capturada">Guardar</button></p></div>
      <div class="card"><b>Importante</b><p class="sub">Varias personas pueden ocupar plazas de la misma clave, horas y código de movimiento. Aquí defines cuántas plazas existen; después las asignas una por una en «Asignar plaza».</p></div></div>`;
  // El grupo laboral depende del tipo de la categoría (docente o no docente)
  const ajustaGrupos = () => {
    const c = categorias.find((x) => x.clave === $("#categoria").value);
    $("#grupoLaboral").innerHTML = opciones(GRUPOS[c ? c.grupo : "Docente"]);
  };
  // Si la jornada de la categoría fija las horas (según el tabulador), se ponen solas y no se pueden cambiar
  const ajustaHoras = () => {
    const c = categorias.find((x) => x.clave === $("#categoria").value);
    const fijas = c ? +c.horas_fijas : 0;
    $("#horas").readOnly = !!fijas;
    if (fijas) $("#horas").value = fijas;
    $("#avisoHoras").textContent = fijas ? `La jornada de esta categoría (${c.jornada}) fija ${fijas} horas.` : "Esta categoría permite capturar las horas (1 a 40).";
  };
  $("#categoria").onchange = () => { ajustaGrupos(); ajustaHoras(); };
  ajustaGrupos();
  ajustaHoras();
  $("#guardar").onclick = async () => {
    if (!valido("#formPlaza")) return;
    try {
      const r = await api("plazas.php", { categoria: $("#categoria").value, horas: $("#horas").value, cantidad: $("#cantidad").value, areas: [...document.querySelectorAll(".areaIndividual")].map((s) => s.value), grupo_laboral: $("#grupoLaboral").value, cod: $("#codigo").value });
      alert("Plazas creadas: " + r.claves.join(", "));
      location.hash = "#/inventario";
    } catch (err) { $("#error").textContent = err.message; }
  };
}

// ----- Asignar plaza: primero se elige Docente o No docente y solo se muestran las plazas y personas de ese tipo -----
async function vAsignar() {
  const [disponibles, personal] = await Promise.all([api("catalogos.php?t=disponibles"), api("catalogos.php?t=personal")]);
  $("#main").innerHTML = `<h1>Asignar plaza</h1><p class="sub">Elige si la plaza es para docente o no docente; solo verás las plazas disponibles y el personal de ese tipo.</p>
    <div class="form"><div class="card" id="formAsignar">
      <div class="fg"><label>Tipo de personal</label>
        <label class="radio"><input type="radio" name="grupo" value="Docente" checked> Docente</label>
        <label class="radio"><input type="radio" name="grupo" value="No Docente"> No docente</label></div>
      <div class="fg"><label>Plaza disponible (clave · horas · código)</label><select id="plaza" required></select></div>
      <div class="fg"><label>Persona</label><select id="persona" required></select></div>
      <div class="row2"><div class="fg"><label>Tipo de asignación</label><select id="tipo"><option value="DEFINITIVA">Definitiva</option><option value="TEMPORAL">Temporal (con fecha de fin)</option></select></div>
        <div class="fg"><label>Fecha de inicio</label><input id="inicio" type="date" value="${hoy()}" min="${hoy()}" max="${anioMasHoy(2)}" required title="Desde hoy hasta dentro de 2 años; no se permiten fechas pasadas"></div></div>
      <div class="fg" id="bloqueFin" style="display:none"><label>Fecha de fin</label><input id="fin" type="date" min="${hoy()}" max="${anioMasHoy(7)}" title="Debe ser posterior o igual a la fecha de inicio"></div>
      <div class="err" id="error"></div><button class="btn" id="asignar" title="Asigna la plaza elegida a la persona elegida">Asignar plaza</button></div>
      <div class="card"><b>Disponibilidad</b><p class="sub" id="aviso"></p></div></div>`;

  const grupo = () => document.querySelector('input[name="grupo"]:checked').value;
  const avisar = () => {
    const x = disponibles[$("#plaza").value];
    $("#aviso").textContent = x ? `Hay ${x.disponibles} plaza(s) libres de ${x.clave_categoria} · ${x.horas} h · código ${x.codigo_movimiento}. Al asignar quedarán ${x.disponibles - 1}.`
      : `Selecciona una plaza para ver cuántas hay disponibles para ${grupo()}.`;
  };
  // Al cambiar el radio se vuelven a llenar la lista de plazas y la de personas
  const actualizar = () => {
    const g = grupo();
    const plazas = disponibles.map((x, i) => ({ x, i })).filter((o) => o.x.grupo === g);
    $("#plaza").innerHTML = `<option value="">${plazas.length ? "Selecciona..." : "No hay plazas libres de este tipo"}</option>` +
      plazas.map(({ x, i }) => `<option value="${i}">${x.clave_categoria} · ${x.horas} h · ${x.codigo_movimiento} ${x.condicion} — ${oracion(x.categoria)} (${x.disponibles} disponible${x.disponibles > 1 ? "s" : ""})</option>`).join("");
    const gente = personal.filter((p) => p.tipo === g);
    $("#persona").innerHTML = `<option value="">${gente.length ? "Selecciona..." : "No hay personal de este tipo: regístralo en Gestión de personal"}</option>` +
      gente.map((p) => `<option value="${p.id_personal}">${p.nombre} · ${p.horas_actuales} h asignadas</option>`).join("");
    avisar();
  };
  actualizar();
  document.querySelectorAll('input[name="grupo"]').forEach((r) => { r.onchange = actualizar; });
  $("#plaza").onchange = avisar;
  $("#tipo").onchange = (e) => {
    $("#bloqueFin").style.display = e.target.value === "TEMPORAL" ? "" : "none";
    $("#fin").required = e.target.value === "TEMPORAL";
  };
  $("#inicio").onchange = () => { $("#fin").min = $("#inicio").value || hoy(); };      // el fin no puede ser antes del inicio
  $("#inicio").onchange();
  $("#asignar").onclick = async () => {
    if (!valido("#formAsignar")) return;
    const x = disponibles[$("#plaza").value];
    try {
      const r = await api("asignaciones.php", { clave_categoria: x.clave_categoria, horas: x.horas, cod: x.codigo_movimiento, id_personal: $("#persona").value, tipo: $("#tipo").value, fecha_inicio: $("#inicio").value, fecha_fin: $("#fin").value || null });
      aviso("Plaza asignada: " + r.clave);
      vAsignar().catch(mostrarError);
    } catch (err) { $("#error").textContent = err.message; }
  };
}

// ----- Inventario general de plazas (concentrado): cuántas existen y cuántas están libres, con el registro de plazas -----
async function vInventarioGeneral() {
  const filas = await api("concentrado.php");
  const puedeEditar = [RH, ADMIN].includes(S.rol);
  $("#main").innerHTML = `<div class="head"><div><h1>Inventario General de Plazas</h1><p class="sub">Cuántas plazas existen y cuántas están libres, por clave, horas y código de movimiento.</p></div>
      ${puedeEditar ? `<div><button class="btn" title="Asigna una plaza libre a una persona" onclick="location.hash='#/asignar'">Asignar plaza</button> <button class="btn" title="Da de alta plazas nuevas (clave, horas, código y cantidad)" onclick="location.hash='#/plaza'">+ Registrar plazas</button></div>` : ""}</div>
    <div class="tools"><input id="texto" placeholder="Buscar por clave o categoría"><select id="grupo"><option value="">Todos los tipos</option><option>Docente</option><option>No Docente</option></select></div>
    <table class="dark"><thead><tr><th title="Clave de la categoría en el tabulador">Clave</th><th>Categoría</th><th title="Horas semanales">Horas</th><th title="Código de movimiento: 10 Base, 95 Provisional, 20 Temporal">Código</th><th title="Plazas que existen con esa clave, horas y código">Total</th><th>Ocupadas</th><th title="Disponibles para asignar o convocar">Libres</th><th>Licencia</th><th>En revisión</th><th>Acciones</th></tr></thead><tbody id="cuerpo"></tbody></table>`;
  const pintar = () => {
    const t = $("#texto").value.toLowerCase(), g = $("#grupo").value;
    $("#cuerpo").innerHTML = filas.filter((x) => (x.clave_categoria + x.categoria).toLowerCase().includes(t) && (!g || x.grupo === g)).map((x) => `<tr>
      <td><b>${x.clave_categoria}</b><small>${x.grupo}</small></td><td>${oracion(x.categoria)}</td><td>${x.horas}</td><td>${x.codigo_movimiento} · ${x.condicion}</td>
      <td><b>${x.total}</b></td><td>${x.ocupadas}</td><td>${+x.libres ? `<span class="b Libre">${x.libres}</span>` : 0}</td><td>${x.en_licencia}</td><td>${x.en_revision}</td>
      <td>${puedeEditar && +x.libres ? `<button type="button" class="ba baja" data-clave="${x.clave_categoria}" data-horas="${x.horas}" data-codigo="${x.codigo_movimiento}" data-libres="${x.libres}" title="Da de baja una cantidad de plazas libres de esta clave, horas y código">Quitar libres</button>` : ""}</td></tr>`).join("")
      || vacio(10, "Sin plazas registradas todavía. Usa «Registrar plazas» o «Importar datos».");
  };
  $("#texto").oninput = pintar; $("#grupo").onchange = pintar;
  $("#cuerpo").onclick = quitarLibres;
  pintar();
}

// «Quitar libres»: da de baja (y si se quiere, elimina) varias plazas libres de una misma clave, horas y código
async function quitarLibres(e) {
  const d = e.target.dataset;
  if (!d.clave) return;
  e.preventDefault();
  const cantidad = parseInt(prompt(`¿Cuántas plazas libres de ${d.clave} · ${d.horas} h · código ${d.codigo} quieres quitar? (máximo ${d.libres})`, d.libres), 10);
  if (!cantidad || cantidad < 1 || cantidad > +d.libres) return;
  const motivo = prompt("Motivo de la baja:");
  if (!motivo || !motivo.trim()) return;
  const eliminar = confirm(`Se darán de baja ${cantidad} plaza(s) libre(s).\n\n¿Quieres eliminarlas también definitivamente?\nAceptar = sí, eliminar (no se puede deshacer)\nCancelar = solo dar de baja`);
  try {
    const r = await api("plazas.php", { accion: "baja_grupo", clave_categoria: d.clave, horas: d.horas, codigo: d.codigo, cantidad, motivo, operacion: eliminar ? "baja_y_eliminar" : "baja" });
    alert(`Listo: ${r.hechas} plaza(s) procesadas.` + (r.errores.length ? "\n\nNo se pudieron procesar:\n" + r.errores.join("\n") : ""));
    vInventarioGeneral().catch(mostrarError);
  } catch (err) { alert(err.message); }
}

// ----- Tabulador salarial: se consulta por año y zona; RH y administrador editan importes y administran los años -----
async function vTabulador(zona = "Zona III", anio = "") {
  const r = await api(`tabulador.php?zona=${encodeURIComponent(zona)}${anio ? "&anio=" + anio : ""}`);
  const puedeEditar = [RH, ADMIN].includes(S.rol);
  const vigente = (r.anios.find((a) => +a.anio === +r.anio) || {}).vigente == 1;
  // Años en que se puede crear un tabulador: del año actual a 5 años adelante, sin repetir los que ya existen
  const anioActual = new Date().getFullYear(), anioMax = anioActual + 5, usados = r.anios.map((a) => +a.anio);
  let anioSugerido = anioActual; while (usados.includes(anioSugerido) && anioSugerido < anioMax) anioSugerido++;
  $("#main").innerHTML = `<div class="head"><div><h1>Tabulador Salarial ${r.anio}</h1><p class="sub">Estructura de sueldos base, percepciones y niveles salariales autorizados. ${vigente ? "Es el tabulador vigente." : "No es el tabulador vigente."}</p></div>
      ${puedeEditar ? `<div><button class="btn sec" id="nuevoAnio" title="Crea el tabulador de otro año copiando el vigente; después editas los importes">+ Nuevo año (copiar)</button> ${vigente ? "" : '<button class="btn" id="activar" title="Las convocatorias y los sueldos usarán los importes de este año">Usar este año como vigente</button>'}</div>` : ""}</div>
    ${puedeEditar ? `<div class="card" id="formAnio" style="display:none;max-width:520px;margin-bottom:14px">
      <div class="fg"><label>Año del nuevo tabulador (de ${anioActual} a ${anioMax})</label><input id="anioNuevo" type="number" min="${anioActual}" max="${anioMax}" step="1" value="${anioSugerido}" required title="Solo se permiten años desde ${anioActual} hasta ${anioMax}"></div>
      <p class="sub">Se copia el tabulador vigente y después editas los importes. No se pueden crear tabuladores de años pasados ni repetir uno que ya existe.</p>
      <div class="err" id="errorAnio"></div><button class="btn sec" id="cancelarAnio">Cancelar</button> <button class="btn" id="crearAnio">Crear tabulador</button></div>` : ""}
    <div class="tools"><input id="texto" placeholder="Buscar por clave o categoría"><select id="zona">${opciones(["Zona III", "Zona II"], zona)}</select>
      <select id="anio">${r.anios.map((a) => `<option value="${a.anio}"${+a.anio === +r.anio ? " selected" : ""}>${a.anio}${a.vigente == 1 ? " (vigente)" : ""}</option>`).join("")}</select>
      ${puedeEditar && r.faltan.length ? `<select id="nivelNuevo"><option value="">Agregar categoría al tabulador...</option>${r.faltan.map((x) => `<option value="${x.clave}">${x.clave} · ${x.descripcion}</option>`).join("")}</select><button class="btn sec" id="agregarNivel" title="Agrega la categoría elegida a este año y zona; después capturas sus importes">Agregar nivel</button>` : ""}</div>
    <table><thead><tr><th>Clave puesto</th><th>Categoría / Denominación</th><th title="Concepto 07: sueldo base">Sueldo base</th><th title="Suma de los demás conceptos salariales">Compensación</th><th title="Sueldo base + compensación">Percepción total</th><th>Estatus</th><th>Acciones</th></tr></thead><tbody id="cuerpo"></tbody></table>`;
  const pintar = () => {
    const t = $("#texto").value.toLowerCase();
    $("#cuerpo").innerHTML = r.filas.filter((f) => (f[0] + f[1]).toLowerCase().includes(t)).map((f) =>
      `<tr><td><b>${f[0]}</b></td><td>${oracion(f[1])}</td><td>${dinero(f[2])}</td><td>${dinero(f[3])}</td><td><b>${dinero(f[2] + f[3])}</b></td><td>${etiqueta(normaliza(f[4]))}</td>
       <td>${puedeEditar ? `<a href="#/tabuladoreditar?clave=${f[0]}&zona=${encodeURIComponent(zona)}&anio=${r.anio}" class="ba editar" title="Editar los importes de esta categoría">Editar</a>` : ""}</td></tr>`).join("")
      || vacio(7, "No hay tabulador cargado para este año y zona. Ejecuta 02_datos_tabulador_2026.sql o crea el año con «Nuevo año».");
  };
  $("#texto").oninput = pintar;
  $("#zona").onchange = (e) => vTabulador(e.target.value, $("#anio").value).catch(mostrarError);
  $("#anio").onchange = (e) => vTabulador($("#zona").value, e.target.value).catch(mostrarError);
  if (puedeEditar) {
    $("#nuevoAnio").onclick = () => { const f = $("#formAnio"); f.style.display = f.style.display === "none" ? "" : "none"; $("#anioNuevo").focus(); };
    $("#cancelarAnio").onclick = () => { $("#formAnio").style.display = "none"; $("#errorAnio").textContent = ""; };
    $("#crearAnio").onclick = async () => {
      const campo = $("#anioNuevo"), anio = +campo.value;
      if (!Number.isInteger(anio) || anio < anioActual || anio > anioMax) return ($("#errorAnio").textContent = `El año debe estar entre ${anioActual} y ${anioMax}.`);
      if (usados.includes(anio)) return ($("#errorAnio").textContent = `Ya existe el tabulador ${anio}.`);
      try { await api("tabulador.php", { accion: "nueva_version", anio }); aviso(`Tabulador ${anio} creado (copia del vigente). Ahora edita sus importes.`); vTabulador(zona, anio).catch(mostrarError); }
      catch (err) { $("#errorAnio").textContent = err.message; }
    };
    if ($("#activar")) $("#activar").onclick = async () => {
      if (!confirm(`¿Usar el tabulador ${r.anio} como vigente? Las convocatorias y los sueldos usarán sus importes.`)) return;
      try { await api("tabulador.php", { accion: "activar", anio: r.anio }); aviso(`El tabulador ${r.anio} ahora es el vigente.`); vTabulador(zona, r.anio).catch(mostrarError); } catch (err) { alert(err.message); }
    };
  }
  if ($("#agregarNivel")) $("#agregarNivel").onclick = async () => {
    if (!$("#nivelNuevo").value) return alert("Elige la categoría que quieres agregar.");
    try {
      await api("tabulador.php", { accion: "agregar_nivel", anio: r.anio, zona, clave: $("#nivelNuevo").value });
      location.hash = `#/tabuladoreditar?clave=${$("#nivelNuevo").value}&zona=${encodeURIComponent(zona)}&anio=${r.anio}`;   // se abre para capturar los importes
    } catch (err) { alert(err.message); }
  };
  pintar();
}

// Editar los importes de un nivel (categoría x zona x año)
async function vTabuladorEditar() {
  const clave = parametro("clave"), zona = parametro("zona"), anio = parametro("anio");
  const n = await api(`tabulador.php?clave=${encodeURIComponent(clave)}&zona=${encodeURIComponent(zona)}&anio=${anio}`);
  $("#main").innerHTML = `<h1>Editar tabulador</h1><p class="sub">${clave} · ${oracion(n.descripcion)} · ${zona} · ${anio}</p>
    <div class="card" id="formNivel" style="max-width:640px">
      ${n.importes.map((i) => `<div class="fg"><label>Concepto ${i.concepto}${i.descripcion ? " — " + i.descripcion : ""}</label><input class="importe" data-concepto="${i.concepto}" type="number" min="0" max="999999.99" step="0.01" value="${i.importe}" required></div>`).join("")}
      <div class="fg"><label>Estatus del nivel</label><select id="estatus"><option value="VIGENTE"${n.estatus === "VIGENTE" ? " selected" : ""}>Vigente</option><option value="EN_REVISION"${n.estatus === "EN_REVISION" ? " selected" : ""}>En revisión</option><option value="INACTIVO"${n.estatus === "INACTIVO" ? " selected" : ""}>Inactivo</option></select></div>
      <div class="err" id="error"></div><button class="btn sec" onclick="history.back()">Cancelar</button> <button class="btn" id="guardar" title="Guarda los importes y el estatus de este nivel">Guardar cambios</button> <button class="btn peligro ico-basura" id="eliminarNivel" title="Quita esta categoría del tabulador de este año y zona (se borran sus importes)">Eliminar nivel</button>
      <div class="ayuda-inline"><b>¿Qué hace «Eliminar nivel»?</b><br>Quita la categoría <b>${clave}</b> del tabulador de <b>${anio}</b> en <b>${zona}</b> y borra sus importes de ese año y zona. No afecta a otros años ni a la otra zona.
        Las plazas ya registradas con esa clave no se borran, pero mostrarán «—» en el sueldo mientras la categoría no esté en el tabulador. Si solo quieres dejar de usarla, mejor cambia su estatus a <b>Inactivo</b>.</div></div>`;
  $("#eliminarNivel").onclick = async () => {
    if (!confirm(`¿Quitar la categoría ${clave} del tabulador ${anio} (${zona})?\n\nSe borran sus importes de ese año y zona. Las plazas con esa clave seguirán existiendo, pero sin sueldo calculado.`)) return;
    try { await api("tabulador.php", { accion: "eliminar_nivel", id_nivel: n.id_nivel }); aviso(`Categoría ${clave} eliminada del tabulador ${anio}.`); location.hash = "#/tabuladores"; } catch (err) { alert(err.message); }
  };
  $("#guardar").onclick = async () => {
    if (!valido("#formNivel")) return;
    const importes = {};
    document.querySelectorAll(".importe").forEach((c) => { importes[c.dataset.concepto] = c.value; });
    try { await api("tabulador.php", { accion: "actualizar", id_nivel: n.id_nivel, importes, estatus: $("#estatus").value }); aviso(`Cambios guardados en ${clave}.`); location.hash = "#/tabuladores"; }
    catch (err) { $("#error").textContent = err.message; }
  };
}

// ----- Gestión de personal: registrar, editar, dar de baja y eliminar (solo administrador y Recursos Humanos) -----
let verBajas = false;

async function vPersonal() {
  const filas = await api("personal.php" + (verBajas ? "?bajas=1" : ""));
  $("#main").innerHTML = `<div class="head"><div><h1>Gestión de Personal</h1><p class="sub">Administración de expedientes, asignación de docentes y estatus laboral.</p></div>
      <button class="btn" title="Registra a una persona (docente o no docente)" onclick="location.hash='#/personalnuevo'">+ Registrar Personal</button></div>
    <div class="tools"><input id="texto" placeholder="Buscar por nombre, CURP o RFC...">
      <label class="radio"><input type="checkbox" id="bajas" ${verBajas ? "checked" : ""}> Ver bajas</label></div>
    <table><thead><tr><th>Nombre / Expediente</th><th title="Registro Federal de Contribuyentes y CURP">RFC / CURP</th><th>Departamento</th><th>Plaza asignada</th><th>Puesto</th><th>Estatus</th><th>Acciones</th></tr></thead><tbody id="cuerpo"></tbody></table>`;
  const pintar = () => {
    const t = $("#texto").value.toLowerCase();
    $("#cuerpo").innerHTML = filas.filter((f) => (f.nombre + f.rfc + f.curp).toLowerCase().includes(t)).map((f) => `<tr>
      <td><b>${f.nombre}</b><small>Exp. ${f.expediente || "—"}</small></td><td>${f.rfc || "—"}<small>${f.curp}</small></td><td>${f.depto}</td><td>${f.plaza}</td><td>${f.puesto}</td>
      <td>${etiqueta(normaliza(f.estatus))}</td>
      <td class="acc"><button type="button" class="ba editar" data-editar="${f.id}" title="Editar los datos de esta persona">Editar</button>
        ${verBajas ? `<button type="button" class="ba eliminar" data-eliminar="${f.id}" title="Borra a la persona definitivamente. No se puede deshacer">Eliminar</button>` : `<button type="button" class="ba baja" data-baja="${f.id}" data-nombre="${f.nombre}" title="Da de baja a la persona (finaliza sus asignaciones)">Dar de baja</button>`}</td></tr>`).join("")
      || vacio(7, verBajas ? "No hay personal dado de baja." : "No hay personal registrado. Usa «Registrar Personal» o «Importar datos».");
  };
  $("#texto").oninput = pintar;
  $("#bajas").onchange = (e) => { verBajas = e.target.checked; vPersonal().catch(mostrarError); };
  $("#cuerpo").onclick = async (e) => {
    const d = e.target.dataset;
    if (!d.editar && !d.baja && !d.eliminar) return;
    e.preventDefault();
    try {
      if (d.editar) { location.hash = "#/personaleditar?id=" + d.editar; return; }
      if (d.baja) {
        const motivo = prompt(`Motivo de la baja de ${d.nombre}:\n(Si tiene plaza asignada, la plaza quedará libre.)`);
        if (!motivo || !motivo.trim()) return;
        await api("personal.php", { accion: "baja", id: d.baja, motivo });
      } else {
        if (!confirm("¿Eliminar definitivamente a esta persona? No se puede deshacer.")) return;
        await api("personal.php", { accion: "eliminar", id: d.eliminar });
      }
      vPersonal().catch(mostrarError);
    } catch (err) { alert(err.message); }
  };
  pintar();
}

// Formulario para registrar o editar personal (con id en la dirección = edición)
async function vPersonalForm() {
  const id = parametro("id");
  const [departamentos, entidades, titulos, sexos, actual] = await Promise.all([
    api("catalogos.php?t=departamentos"), api("catalogos.php?t=entidades"), api("catalogos.php?t=titulos"), api("catalogos.php?t=sexos"), id ? api("personal.php?id=" + id) : Promise.resolve({})]);
  const v = (k) => (actual[k] == null ? "" : actual[k]);
  const fecha = (anios) => { const d = new Date(); d.setFullYear(d.getFullYear() - anios); return d.toISOString().slice(0, 10); };
  const elegida = (valor, actualValor) => (String(valor) === String(actualValor) ? " selected" : "");
  // Cada campo lleva sus reglas (required, pattern, maxlength...). Las revisa valido() antes de guardar.
  const campo = (idCampo, texto, reglas = "", valor = "") => `<div class="fg"><label>${texto}</label><input id="${idCampo}" value="${valor}" ${reglas}></div>`;
  const textoNombre = 'pattern="' + PATRON.nombre + '" maxlength="60" data-letras title="Solo letras, espacios, apóstrofo, punto y guion"';

  $("#main").innerHTML = `<h1>${id ? "Editar personal" : "Registrar personal"}</h1><p class="sub">Los datos se validan antes de guardar; el RFC y la CURP deben corresponder a la persona.</p>
    <div class="card" id="formPersona" style="max-width:780px">
      <div class="row2"><div class="fg"><label>Título (catálogo)</label><select id="titulo"><option value="">Sin título</option>${titulos.map((x) => `<option value="${x.abreviatura}" title="${x.nombre}"${elegida(x.abreviatura, v("titulo"))}>${x.abreviatura} — ${x.nombre}</option>`).join("")}</select></div>
        ${campo("nombres", "Nombre(s)", "required " + textoNombre, v("nombres"))}</div>
      <div class="row2">${campo("paterno", "Apellido paterno", "required " + textoNombre, v("paterno"))}${campo("materno", "Apellido materno", textoNombre, v("materno"))}</div>
      <div class="row2"><div class="fg"><label>Sexo (catálogo)</label><select id="sexo" required><option value="">Selecciona...</option>
          ${sexos.map((s) => `<option value="${s.id}"${elegida(s.id, v("id_sexo"))}>${s.nombre}</option>`).join("")}</select></div>
        ${campo("nacimiento", "Fecha de nacimiento", `type="date" required min="${fecha(100)}" max="${fecha(18)}"`, v("nacimiento"))}</div>
      <div class="row2"><div class="fg"><label>Lugar de nacimiento: entidad (catálogo nacional)</label><select id="entidad" required><option value="">Selecciona la entidad...</option>
          ${entidades.map((e) => `<option value="${e.id_entidad}"${elegida(e.id_entidad, v("id_entidad"))}>${e.nombre}</option>`).join("")}</select></div>
        <div class="fg" id="celdaMunicipio"></div></div>
      <div class="row2">${campo("rfc", "RFC", `required maxlength="13" pattern="${PATRON.rfc}" title="4 letras, 6 dígitos de fecha y 3 de homoclave"`, v("rfc"))}
        ${campo("curp", "CURP", `required maxlength="18" pattern="${PATRON.curp}" title="18 caracteres de la CURP"`, v("curp"))}</div>
      <div class="row2"><div class="fg"><label>Tipo de personal</label><select id="tipo" required><option${elegida("Docente", v("tipo"))}>Docente</option><option${elegida("No Docente", v("tipo"))}>No Docente</option></select></div>
        <div class="fg"><label>Departamento</label><select id="depto"><option value="">—</option>${departamentos.map((d) => `<option value="${d.id_departamento}"${elegida(d.id_departamento, v("id_departamento"))}>${d.nombre}</option>`).join("")}</select></div></div>
      ${campo("expediente", "Número de expediente o control (máx. 12 caracteres)", `maxlength="12" pattern="${PATRON.expediente}" title="Letras, números y guion; máximo 12"`, v("expediente"))}
      <div class="err" id="error"></div><button class="btn sec" onclick="history.back()">Cancelar</button> <button class="btn" id="guardar" title="Guarda la información capturada">${id ? "Guardar cambios" : "Guardar"}</button></div>`;

  // Normalización al escribir: nombres con mayúscula inicial; RFC, CURP y expediente en mayúsculas
  // El municipio es un catálogo que depende de la entidad de nacimiento; si esa entidad aún no tiene municipios cargados, se acepta texto
  const pintarMunicipio = async (idEntidad, idSel, texto) => {
    const celda = $("#celdaMunicipio");
    if (!idEntidad) { celda.innerHTML = `<label>Municipio de nacimiento (catálogo)</label><select id="municipio" disabled><option>Primero elige la entidad</option></select>`; return; }
    const lista = await api("catalogos.php?t=municipios&entidad=" + idEntidad);
    celda.innerHTML = lista.length
      ? `<label>Municipio de nacimiento (catálogo)</label><select id="municipio" required><option value="">Selecciona el municipio...</option>${lista.map((m) => `<option value="${m.id}"${String(m.id) === String(idSel) ? " selected" : ""}>${m.nombre}</option>`).join("")}</select>`
      : `<label>Ciudad o municipio de nacimiento</label><input id="municipio" data-letras maxlength="80" pattern="[A-Za-zÁÉÍÓÚÜÑáéíóúüñ' .,\\-]{2,80}" title="Solo letras y signos básicos" value="${texto || ""}"><small class="mut">El catálogo de municipios de esta entidad aún no está cargado (Importar datos > Municipios INEGI); por ahora se escribe.</small>`;
  };
  $("#entidad").onchange = (e) => pintarMunicipio(e.target.value, "", "").catch(mostrarError);
  pintarMunicipio(v("id_entidad"), v("id_municipio"), v("municipio")).catch(mostrarError);
  ["nombres", "paterno", "materno"].forEach((c) => { $("#" + c).onchange = (e) => { e.target.value = normalizaNombre(e.target.value); }; });
  ["rfc", "curp", "expediente"].forEach((c) => { $("#" + c).oninput = (e) => { e.target.value = e.target.value.toUpperCase(); }; });
  $("#guardar").onclick = async () => {
    if (!valido("#formPersona")) return;
    try {
      await api("personal.php", { accion: id ? "editar" : "crear", id, titulo: $("#titulo").value, nombres: $("#nombres").value, apellido_paterno: $("#paterno").value, apellido_materno: $("#materno").value,
        id_sexo: $("#sexo").value, fecha_nacimiento: $("#nacimiento").value, id_entidad: $("#entidad").value, municipio: $("#municipio").tagName === "SELECT" ? "" : $("#municipio").value, id_municipio: $("#municipio").tagName === "SELECT" ? $("#municipio").value : "", rfc: $("#rfc").value, curp: $("#curp").value,
        tipo: $("#tipo").value, id_departamento: $("#depto").value, expediente: $("#expediente").value });
      location.hash = "#/personal";
    } catch (err) { $("#error").textContent = err.message; }
  };
}

// ----- Dictámenes SFP -----
async function vSfp() {
  const [datos, plazasLista] = await Promise.all([api("dictamenes_sfp.php"), api("plazas.php")]);
  const disponibles = plazasLista.map((p) => ({ ...p, estatus: normaliza(p.estatus) })).filter((p) => p.estatus !== "Cancelada");   // las bajas no se pueden dictaminar
  const minFecha = `${new Date().getFullYear() - 1}-01-01`;
  const textoPlaza = (p) => `${p.clave} · ${p.horas} h · ${ETIQUETAS[p.estatus] || p.estatus} · ${p.titular || "Sin titular"}`;
  $("#main").innerHTML = `<div class="head"><div><h1>Dictámenes SFP</h1><p class="sub">Registro y consulta de dictámenes emitidos por la Secretaría de la Función Pública.</p></div><button class="btn" id="nuevo" title="Abre el formulario para registrar un dictamen">+ Nuevo Dictamen</button></div>
    <div class="card" id="formulario" style="display:none;margin-bottom:14px">
      <div class="row2"><div class="fg"><label>No. de dictamen</label><input id="numero" required maxlength="30" pattern="${PATRON.dictamen}" title="3 a 30 caracteres: letras, números, guion o diagonal"></div><div class="fg"><label>Folio</label><input id="folio" maxlength="20" pattern="${PATRON.folio}" title="Letras, números y guion; máximo 20"></div></div>
      <div class="row2"><div class="fg"><label>Fecha de emisión</label><input id="fecha" type="date" required min="${minFecha}" max="${hoy()}" title="Fecha en que la SFP emitió el dictamen: no puede ser futura ni anterior al ${minFecha.slice(0, 4)}"><small class="mut">Entre el 1 de enero de ${minFecha.slice(0, 4)} y hoy.</small></div><div class="fg"><label>Tipo</label><select id="tipo">${opciones(datos.tipos)}</select></div></div>
      <div class="row2"><div class="fg"><label>Estatus SFP</label><select id="estatus">${opciones(datos.estatus)}</select></div>
        <div class="fg"><label>Plazas afectadas (Ctrl + clic para elegir varias)</label>
          <input id="buscaPlaza" placeholder="Buscar por clave o titular" title="Filtra la lista; las plazas ya elegidas se conservan">
          <select id="plazasAfectadas" multiple size="5" required title="Elige las plazas a las que aplica el dictamen"></select></div></div>
      <div class="detalle-plazas" id="detallePlazas"></div>
      <div class="err" id="error"></div><button class="btn" id="guardar" title="Guarda la información capturada">Guardar dictamen</button></div>
    <table><thead><tr><th>No. de dictamen / Folio</th><th>Fecha emisión</th><th>Tipo</th><th>Plazas afectadas</th><th>Estatus SFP</th></tr></thead><tbody>
      ${datos.dictamenes.map((d) => `<tr><td><b>${d.numero}</b><small>Folio: ${d.folio || "—"}</small></td><td>${d.fecha}</td><td>${d.tipo}</td><td title="${d.plazas}"><b>${d.plazas_n} plaza(s)</b><small>${d.plazas || "—"}</small></td>
        <td><select class="cambiaEstatus" data-id="${d.id}" title="Cambia el estatus del dictamen">${opciones(datos.estatus, d.estatus)}</select></td></tr>`).join("") || vacio(5, "Aún no hay dictámenes registrados.")}</tbody></table>`;

  // Lista de plazas con su información, para elegir sin equivocarse; la selección se conserva al buscar
  const elegidas = new Set();
  const pintarLista = () => {
    const t = $("#buscaPlaza").value.toLowerCase();
    $("#plazasAfectadas").innerHTML = disponibles.filter((p) => elegidas.has(p.clave) || (p.clave + (p.titular || "")).toLowerCase().includes(t))
      .map((p) => `<option value="${p.clave}"${elegidas.has(p.clave) ? " selected" : ""}>${textoPlaza(p)}</option>`).join("");
  };
  const pintarDetalle = () => {
    const lista = disponibles.filter((p) => elegidas.has(p.clave));
    $("#detallePlazas").innerHTML = lista.length
      ? `<b>${lista.length} plaza(s) elegida(s):</b><ul style="margin:6px 0 0;padding-left:18px">${lista.map((p) => `<li><b>${p.clave}</b> · ${p.grupo} · ${p.horas} h · código ${p.cod} · ${ETIQUETAS[p.estatus] || p.estatus} · ${p.titular ? "Titular: " + p.titular : "Sin titular"}${p.depto ? " · " + p.depto : ""}</li>`).join("")}</ul>`
      : `<span class="mut">Aquí verás el detalle de las plazas que elijas (clave, horas, estatus y titular).</span>`;
  };
  $("#buscaPlaza").oninput = pintarLista;
  $("#plazasAfectadas").onchange = () => {
    [...$("#plazasAfectadas").options].forEach((o) => (o.selected ? elegidas.add(o.value) : elegidas.delete(o.value)));
    pintarDetalle();
  };
  pintarLista(); pintarDetalle();

  $("#nuevo").onclick = () => { const f = $("#formulario"); f.style.display = f.style.display === "none" ? "" : "none"; };
  $("#guardar").onclick = async () => {
    if (!valido("#formulario")) return;
    if (!elegidas.size) return ($("#error").textContent = "Elige al menos una plaza afectada.");
    try {
      await api("dictamenes_sfp.php", { numero: $("#numero").value, folio: $("#folio").value, fecha: $("#fecha").value, tipo: $("#tipo").value, estatus: $("#estatus").value, plazas: [...elegidas] });
      aviso("Dictamen registrado con éxito.");
      vSfp().catch(mostrarError);
    } catch (err) { $("#error").textContent = err.message; }
  };
  document.querySelectorAll(".cambiaEstatus").forEach((s) => {
    s.onchange = () => api("dictamenes_sfp.php", { accion: "estatus", id: s.dataset.id, estatus: s.value }).then(() => aviso("Estatus del dictamen actualizado.")).catch((err) => { alert(err.message); vSfp().catch(mostrarError); });
  });
}

// ----- Usuarios (solo administrador, desde el menú de la esquina) -----
async function vUsuarios() {
  const { usuarios, roles } = await api("usuarios.php");
  const selectorRol = (u, elegido) => `<select class="rol" data-id="${u.id}">${opciones(roles, elegido)}</select>`;
  const botonEliminar = (u) => `<button class="btn sec" data-a="eliminar" data-id="${u.id}" title="Elimina la cuenta de este usuario para siempre">Eliminar</button>`;
  // Botones según el estatus de la cuenta
  const acciones = (u) => {
    const rolActual = (u.roles || "").split(", ")[0] || "Docente";
    if (u.estatus === "PENDIENTE") return `${selectorRol(u, "Docente")} <button class="btn" data-a="activar" data-id="${u.id}" title="Activa la cuenta para que pueda entrar al sistema">Activar</button> <button class="btn sec" data-a="rechazar" data-id="${u.id}" title="Rechaza la solicitud de registro">Rechazar</button> ${botonEliminar(u)}`;
    if (u.estatus === "ACTIVA") return `${selectorRol(u, rolActual)} <button class="btn sec" data-a="rol" data-id="${u.id}" title="Guarda el rol elegido para este usuario">Guardar rol</button> <button class="btn sec" data-a="desactivar" data-id="${u.id}" title="Da de baja la cuenta: ya no podrá entrar al sistema">Dar de baja</button> <button class="btn sec" data-a="reiniciar" data-id="${u.id}" title="Genera una contraseña temporal nueva para este usuario">Reiniciar contraseña</button> ${botonEliminar(u)}`;
    return `${selectorRol(u, rolActual)} <button class="btn" data-a="activar" data-id="${u.id}" title="Activa la cuenta para que pueda entrar al sistema">Reactivar</button> ${botonEliminar(u)}`;
  };
  $("#main").innerHTML = `<div class="head"><div><h1>Usuarios</h1><p class="sub">Valida solicitudes de registro, asigna roles y controla el acceso al sistema.</p></div><button class="btn" id="nuevo">+ Nuevo usuario</button></div>
    <div class="card" id="formulario" style="display:none;margin-bottom:14px">
      <div class="row2"><div class="fg"><label>Nombre completo</label><input id="nombre" required maxlength="60" data-letras pattern="${PATRON.nombre}" title="Solo letras, espacios, apóstrofo, punto y guion"></div><div class="fg"><label>Nombre de usuario</label><input id="usuario" required maxlength="20" pattern="${PATRON.usuario}" title="4 a 20 caracteres: minúsculas sin acentos, números, punto, guion o guion bajo"></div></div>
      <div class="row2"><div class="fg"><label>Correo</label><input id="correo" type="email" required maxlength="150"></div><div class="fg"><label>Contraseña (vacío = temporal automática)</label><input id="password" type="password" pattern="${PATRON.password}" title="${TEXTO_PASSWORD}"></div></div>
      <div class="fg"><label>Rol</label><select id="rolNuevo">${opciones(roles)}</select></div><div class="err" id="error"></div><button class="btn" id="crear" title="Crea el registro con los datos capturados">Crear usuario</button></div>
    <table><thead><tr><th>Nombre</th><th>Usuario / correo</th><th>Rol</th><th>Estatus</th><th>Último acceso</th><th>Acciones</th></tr></thead><tbody>
      ${usuarios.map((u) => `<tr><td><b>${u.nombre}</b></td><td>${u.usuario}<small>${u.correo}</small></td><td>${u.roles || "—"}</td><td>${etiqueta(u.estatus)}</td><td>${u.ultimo_acceso || "—"}</td><td class="acc">${acciones(u)}</td></tr>`).join("")}</tbody></table>`;

  $("#nuevo").onclick = () => { const f = $("#formulario"); f.style.display = f.style.display === "none" ? "" : "none"; };
  $("#crear").onclick = async () => {
    if (!valido("#formulario")) return;
    try {
      const r = await api("usuarios.php", { accion: "crear", nombre: $("#nombre").value, usuario: $("#usuario").value, correo: $("#correo").value, password: $("#password").value, rol: $("#rolNuevo").value });
      alert("Usuario creado. Contraseña: " + r.password + "\nEntrégala al usuario; solo se muestra ahora.");
      vUsuarios().catch(mostrarError);
    } catch (err) { $("#error").textContent = err.message; }
  };
  $("#main").onclick = async (e) => {                   // un solo manejador para todos los botones de la tabla
    const boton = e.target.closest("button[data-a]");
    if (!boton) return;
    const id = +boton.dataset.id, accion = boton.dataset.a;
    const rol = (document.querySelector(`.rol[data-id="${id}"]`) || {}).value;
    try {
      if (accion === "activar") await api("usuarios.php", { id, accion: "estatus", estatus: "ACTIVA", rol });
      else if (accion === "rechazar") await api("usuarios.php", { id, accion: "estatus", estatus: "RECHAZADA" });
      else if (accion === "desactivar") { if (!confirm("¿Dar de baja esta cuenta? Ya no podrá iniciar sesión.")) return; await api("usuarios.php", { id, accion: "estatus", estatus: "INACTIVA" }); }
      else if (accion === "eliminar") { if (!confirm("¿Eliminar definitivamente a este usuario? No se puede deshacer.")) return; await api("usuarios.php", { id, accion: "eliminar" }); }
      else if (accion === "rol") await api("usuarios.php", { id, accion: "rol", rol });
      else if (accion === "reiniciar") {
        if (!confirm("¿Generar una contraseña temporal?")) return;
        const r = await api("usuarios.php", { id, accion: "password" });
        alert("Contraseña temporal (entrégala al usuario): " + r.password);
      }
      vUsuarios().catch(mostrarError);
    } catch (err) { alert(err.message); }
  };
}

// ----- Importar datos desde CSV -----
const PLANTILLAS = {
  plazas: "categoria,horas,codigo,grupo_laboral,cantidad\n",
  personal: "titulo,nombres,apellido_paterno,apellido_materno,sexo,fecha_nacimiento,entidad,municipio,rfc,curp,tipo,departamento,expediente,plaza_categoria,plaza_horas,plaza_codigo\n",
  usuarios: "nombre,usuario,correo,rol\n",
  municipios: "entidad,clave_municipio,nombre\n",
};
// Guía de cada importación: [columna, explicación, ¿obligatoria?]
const GUIA = {
  plazas: { resumen: "Registra varias plazas nuevas de una sola vez. Las claves presupuestales se generan solas.", cols: [
    ["categoria", "Clave de la categoría del tabulador, por ejemplo E3519", true], ["horas", "Número de 1 a 40", true], ["codigo", "10 (Base), 95 (Provisional) o 20 (Temporal)", true],
    ["grupo_laboral", "Docente, Administrativo, Servicios o Especialista", true], ["cantidad", "Cuántas plazas crear con esos datos", true]] },
  personal: { resumen: "Registra personal docente o no docente. El RFC y la CURP deben coincidir con el nombre, la fecha de nacimiento, el sexo y la entidad.", cols: [
    ["titulo", "Abreviatura del catálogo, por ejemplo Ing.", false], ["nombres", "Nombre(s) de la persona", true], ["apellido_paterno", "Primer apellido", true], ["apellido_materno", "Segundo apellido", false],
    ["sexo", "Hombre, Mujer, No binario u otra opción del catálogo (o la letra H, M o X)", true], ["fecha_nacimiento", "Formato AAAA-MM-DD; la persona debe tener de 18 a 100 años", true],
    ["entidad", "Clave de la CURP (por ejemplo QR) o nombre del estado", true], ["municipio", "Nombre del municipio, según el catálogo de la entidad", false], ["rfc", "RFC de la persona", true], ["curp", "CURP de la persona", true],
    ["tipo", "Docente o No Docente", true], ["departamento", "Nombre exacto del departamento", false], ["expediente", "Número de expediente, máximo 12 caracteres", false],
    ["plaza_categoria", "Para asignarle una plaza libre al importar: clave de la categoría", false], ["plaza_horas", "Para asignarle una plaza libre: horas de la plaza", false], ["plaza_codigo", "Para asignarle una plaza libre: código de movimiento", false]] },
  usuarios: { resumen: "Solo administrador. Crea varias cuentas a la vez; el sistema genera una contraseña temporal por usuario y la muestra al terminar.", cols: [
    ["nombre", "Nombre completo", true], ["usuario", "Nombre de usuario (4 a 20 caracteres, minúsculas)", true], ["correo", "Correo electrónico", true], ["rol", "Nombre exacto del rol", true]] },
  municipios: { resumen: "Solo administrador. Carga el catálogo de municipios del INEGI. Si un municipio ya existe, se actualiza su nombre.", cols: [
    ["entidad", "Clave del INEGI de 2 dígitos, clave de la CURP o nombre del estado", true], ["clave_municipio", "Clave del municipio, 3 dígitos", true], ["nombre", "Nombre del municipio", true]] },
};
const NOMBRE_TIPO = { plazas: "plazas", personal: "personas", usuarios: "usuarios", municipios: "municipios" };

// Lee un CSV (separado por coma o punto y coma) y lo convierte en una lista de objetos
function leerCsv(texto) {
  const lineas = texto.replace(/^\uFEFF/, "").split(/\r?\n/).filter((l) => l.trim());
  if (lineas.length < 2) return [];
  const sep = (lineas[0].match(/;/g) || []).length > (lineas[0].match(/,/g) || []).length ? ";" : ",";
  const partir = (linea) => {                          // respeta comillas dobles
    const campos = []; let actual = "", entreComillas = false;
    for (let i = 0; i < linea.length; i++) {
      const c = linea[i];
      if (c === '"') { if (entreComillas && linea[i + 1] === '"') { actual += '"'; i++; } else entreComillas = !entreComillas; }
      else if (c === sep && !entreComillas) { campos.push(actual); actual = ""; }
      else actual += c;
    }
    campos.push(actual);
    return campos.map((x) => x.trim());
  };
  const encabezados = partir(lineas[0]).map((x) => x.toLowerCase());
  return lineas.slice(1).map((l) => { const v = partir(l); return Object.fromEntries(encabezados.map((k, i) => [k, v[i] || ""])); });
}

async function vImportar() {
  const tipos = [["plazas", "Plazas"], ["personal", "Personal (docentes y administrativos)"]];
  if (S.rol === ADMIN) tipos.push(["usuarios", "Usuarios"], ["municipios", "Municipios (catálogo INEGI)"]);
  $("#main").innerHTML = `<h1>Importar datos</h1><p class="sub">Carga muchos registros de una sola vez desde un archivo CSV. Sigue los tres pasos; máximo 500 filas por archivo.</p>
    <div class="card" style="max-width:860px">
      <div class="paso"><span class="num">1</span><div><b>Elige qué vas a importar</b>
        <div class="fg" style="margin-top:8px"><select id="tipo" title="Tipo de información que contiene tu archivo">${tipos.map(([v, t]) => `<option value="${v}">${t}</option>`).join("")}</select></div>
        <p class="sub" id="resumenTipo" style="margin-bottom:6px"></p><div id="columnasTipo"></div></div></div>
      <hr style="border:0;border-top:1px solid var(--bd);margin:16px 0">
      <div class="paso"><span class="num">2</span><div><b>Descarga la plantilla y llénala</b>
        <p class="sub" style="margin:4px 0 8px">La plantilla de Excel trae listas desplegables con los catálogos para no escribir a mano. Al terminar, guárdala como «CSV UTF-8».</p>
        <button class="btn" id="plantillaXlsx" title="Archivo de Excel con listas desplegables">Descargar plantilla de Excel</button> <button class="btn sec" id="plantilla" title="Archivo CSV vacío, solo con los encabezados">Descargar plantilla CSV vacía</button></div></div>
      <hr style="border:0;border-top:1px solid var(--bd);margin:16px 0">
      <div class="paso"><span class="num">3</span><div><b>Sube tu archivo y revísalo</b>
        <div class="fg" style="margin-top:8px"><input id="archivo" type="file" accept=".csv,text/csv" title="Selecciona el archivo CSV ya lleno"></div>
        <div id="previa"></div>
        <button class="btn" id="importar" disabled title="Se activa cuando el archivo está listo">Importar</button>
        <div id="resultado" style="margin-top:12px"></div></div></div></div>`;

  let filas = [];
  const tipoActual = () => $("#tipo").value;
  const mostrarGuia = () => {
    const g = GUIA[tipoActual()];
    $("#resumenTipo").textContent = g.resumen;
    $("#columnasTipo").innerHTML = `<small class="mut">Columnas del archivo (<span class="chip obl">obligatoria</span> <span class="chip">opcional</span>):</small>
      <ul class="cols-lista">${g.cols.map(([c, d, o]) => `<li><span class="chip ${o ? "obl" : ""}">${c}</span> ${d}</li>`).join("")}</ul>`;
    reiniciar();
  };
  const reiniciar = () => { filas = []; $("#archivo").value = ""; $("#previa").innerHTML = ""; $("#resultado").innerHTML = ""; $("#importar").disabled = true; $("#importar").textContent = "Importar"; };
  mostrarGuia();
  $("#tipo").onchange = mostrarGuia;
  $("#plantillaXlsx").onclick = () => { location.href = "api/plantilla.php?tipo=" + tipoActual(); };
  $("#plantilla").onclick = () => {
    const t = tipoActual(), enlace = document.createElement("a");
    enlace.href = URL.createObjectURL(new Blob(["\uFEFF" + PLANTILLAS[t]], { type: "text/csv" }));
    enlace.download = "plantilla_" + t + ".csv";
    enlace.click();
  };

  // Al elegir el archivo: se lee y se muestra qué contiene antes de importar
  $("#archivo").onchange = async () => {
    const archivo = $("#archivo").files[0];
    $("#resultado").innerHTML = ""; $("#importar").disabled = true; filas = [];
    if (!archivo) return ($("#previa").innerHTML = "");
    filas = leerCsv(await archivo.text());
    const g = GUIA[tipoActual()];
    if (!filas.length) return ($("#previa").innerHTML = `<p class="err">El archivo «${archivo.name}» está vacío o no tiene encabezados. Usa la plantilla del paso 2.</p>`);
    const encontradas = Object.keys(filas[0]);
    const faltan = g.cols.filter(([c, , o]) => o && !encontradas.includes(c)).map(([c]) => c);
    const sobran = encontradas.filter((c) => !g.cols.some(([n]) => n === c));
    const muestra = filas.slice(0, 5);
    $("#previa").innerHTML = `<div class="ayuda-inline" style="margin-top:0"><b>Archivo leído:</b> ${archivo.name} · <b>${filas.length}</b> fila(s) de ${NOMBRE_TIPO[tipoActual()]} · ${encontradas.length} columna(s)
        ${faltan.length ? `<br><span class="err">Faltan columnas obligatorias: ${faltan.map((c) => `<span class="chip mal">${c}</span>`).join("")}</span>` : `<br><span class="ok">✓ Tiene todas las columnas obligatorias.</span>`}
        ${sobran.length ? `<br>Columnas que no se usarán: ${sobran.map((c) => `<span class="chip">${c}</span>`).join("")}` : ""}
        ${filas.length > 500 ? `<br><span class="err">Máximo 500 filas por archivo: divide el archivo.</span>` : ""}</div>
      <p class="sub" style="margin:8px 0 0">Vista previa de las primeras ${muestra.length} fila(s):</p>
      <div class="previa"><table><thead><tr>${encontradas.map((c) => `<th>${c}</th>`).join("")}</tr></thead><tbody>${muestra.map((f) => `<tr>${encontradas.map((c) => `<td>${f[c] || ""}</td>`).join("")}</tr>`).join("")}</tbody></table></div>`;
    $("#importar").disabled = !!faltan.length || filas.length > 500;
    $("#importar").textContent = `Importar ${filas.length} fila(s)`;
  };

  $("#importar").onclick = async () => {
    if (!filas.length) return;
    const boton = $("#importar"), caja = $("#resultado");
    boton.disabled = true; boton.textContent = "Importando...";
    caja.innerHTML = `<p class="sub">⏳ Importando ${filas.length} fila(s). Espera un momento, no cierres esta pantalla...</p>`;
    try {
      const r = await api("importar.php", { tipo: tipoActual(), filas });
      const mal = r.errores.length;
      caja.innerHTML = `<div class="resumen-imp"><div class="bien"><b>${r.creados}</b>registro(s) creado(s)</div><div class="${mal ? "mal" : "bien"}"><b>${mal}</b>fila(s) con error</div></div>
        ${mal ? `<p class="sub" style="margin-bottom:4px">Estas filas no se importaron; corrígelas en tu archivo y vuelve a subirlo:</p><ul class="lista-err">${r.errores.map((x) => `<li>${x}</li>`).join("")}</ul>` : ""}
        ${tipoActual() === "usuarios" && r.claves.length ? `<div class="ayuda-inline"><b>Contraseñas temporales</b> (anótalas, no se vuelven a mostrar):<pre style="margin:6px 0 0">${r.claves.join("\n")}</pre></div>` : ""}`;
      if (r.creados) aviso(`Importación terminada: ${r.creados} registro(s) creado(s)${mal ? `, ${mal} con error` : ""}.`, mal && !r.creados ? "err" : "ok");
      else aviso("No se creó ningún registro. Revisa los errores.", "err");
      boton.textContent = "Importar de nuevo";
    } catch (err) {
      caja.innerHTML = `<p class="err">No se pudo importar: ${err.message}</p>`;
      boton.disabled = false; boton.textContent = `Importar ${filas.length} fila(s)`;
    }
  };
}

async function vAjustes() {
  const ajustes = await api("ajustes.php");
  const esAdmin = S.rol === ADMIN;
  const deptos = esAdmin ? await api("departamentos.php") : [];
  const TIPOS = { ACADEMICO: "Académico", ADMINISTRATIVO: "Administrativo" };
  $("#main").innerHTML = `<h1>Ajustes</h1><p class="sub">Parámetros del sistema. Los marcados «POR CONFIRMAR» esperan una decisión del cliente.</p>
    <table><thead><tr><th>Ajuste</th><th>Valor</th><th>Descripción</th><th></th></tr></thead><tbody>
    ${ajustes.map((a) => `<tr><td><b>${a.clave}</b></td><td><input class="valor" data-clave="${a.clave}" value="${a.valor || ""}"></td><td>${a.descripcion || ""}</td>
      <td><button class="btn sec" data-guardar="${a.clave}" title="Guarda el valor de este ajuste">Guardar</button></td></tr>`).join("")}</tbody></table>
    ${esAdmin ? `<h3 style="margin-top:28px">Departamentos</h3><p class="sub">Solo el administrador del sistema puede agregarlos, editarlos o eliminarlos. Para eliminar uno, no debe tener personal ni plazas.</p>
    <div class="tools"><input id="nuevoDepto" data-letras maxlength="100" placeholder="Nombre del nuevo departamento" title="Solo letras; sin números"><select id="nuevoTipo" title="Académico (docentes) o administrativo"><option value="ACADEMICO">Académico</option><option value="ADMINISTRATIVO">Administrativo</option></select><button class="btn" id="agregarDepto" title="Agrega el departamento a la lista">+ Agregar departamento</button></div>
    <div class="err" id="errorDepto"></div>
    <table><thead><tr><th>Departamento</th><th>Tipo</th><th title="Personal activo en el departamento">Personal</th><th title="Marcado = disponible para usarse">Activo</th><th>Acciones</th></tr></thead><tbody>
    ${deptos.map((d) => `<tr><td><input class="depNombre" data-dep="${d.id}" data-letras maxlength="100" value="${d.nombre}"></td>
      <td><select class="depTipo" data-dep="${d.id}">${Object.entries(TIPOS).map(([k, v]) => `<option value="${k}"${k === d.tipo ? " selected" : ""}>${v}</option>`).join("")}</select></td>
      <td>${d.personal}</td><td><input type="checkbox" class="depActivo" data-dep="${d.id}"${+d.activo ? " checked" : ""} style="width:auto" title="Un departamento inactivo ya no se ofrece al registrar personal"></td>
      <td class="acc"><button type="button" class="ba editar" data-guardardep="${d.id}" title="Guarda los cambios de nombre, tipo o estado">Guardar cambios</button><button type="button" class="ba eliminar" data-eliminardep="${d.id}" data-nombre="${d.nombre}" title="Elimina el departamento (solo si no tiene personal ni plazas)">Eliminar</button></td></tr>`).join("") || vacio(5, "Aún no hay departamentos.")}</tbody></table>
    <h3 style="margin-top:28px">Catálogos</h3><p class="sub">Agrega, edita o elimina los datos de los catálogos (incluido el tabulador) para mantenerlos actualizados.</p>
    <div class="tools"><select id="catalogo"></select><input id="buscarCat" placeholder="Buscar en el catálogo"></div><div id="zonaCatalogo"></div>
    <h3 style="margin-top:28px">Correo del sistema</h3><p class="sub">Con el correo configurado (archivo api\config_correo.php), cada persona recupera su contraseña sola. Usa el botón para comprobarlo.</p>
    <button class="btn sec" id="probarCorreo" title="Envía un correo de prueba para comprobar la configuración">Enviar correo de prueba a mi cuenta</button> <span id="resCorreo"></span>` : ""}`;

  if (esAdmin) iniciarCatalogos().catch(mostrarError);
  const campo = (clase, id) => document.querySelector(`.${clase}[data-dep="${id}"]`);
  if (esAdmin) $("#agregarDepto").onclick = async () => {
    try { const nom = $("#nuevoDepto").value.trim(); await api("departamentos.php", { accion: "crear", nombre: $("#nuevoDepto").value, tipo: $("#nuevoTipo").value }); aviso(`Departamento «${nom}» agregado con éxito.`); vAjustes().catch(mostrarError); }
    catch (err) { $("#errorDepto").textContent = err.message; }
  };
  $("#main").onclick = async (e) => {
    const clave = e.target.dataset.guardar, dep = e.target.dataset.guardardep, depEliminar = e.target.dataset.eliminardep;
    try {
      if (depEliminar) {
        if (!confirm(`¿Eliminar el departamento «${e.target.dataset.nombre}»?\nSolo se puede si no tiene personal ni plazas. Si solo quieres dejar de usarlo, desmarca «Activo».`)) return;
        await api("departamentos.php", { accion: "eliminar", id: depEliminar });
        aviso(`Departamento «${e.target.dataset.nombre}» eliminado.`);
        return vAjustes().catch(mostrarError);
      }
      if (clave) {
        await api("ajustes.php", { clave, valor: document.querySelector(`.valor[data-clave="${clave}"]`).value });
        e.target.textContent = "Guardado ✓"; setTimeout(() => { e.target.textContent = "Guardar"; }, 1500);
      } else if (dep) {
        await api("departamentos.php", { accion: "editar", id: dep, nombre: campo("depNombre", dep).value, tipo: campo("depTipo", dep).value, activo: campo("depActivo", dep).checked });
        aviso("Departamento actualizado con éxito.");
      }
    } catch (err) { alert(err.message); }
  };
}

// ----- Administración de catálogos (solo administrador): se elige el catálogo y se editan sus filas -----
let catalogoActual = null;

async function iniciarCatalogos() {
  const lista = await api("catalogos_admin.php");
  $("#catalogo").innerHTML = lista.map((c) => `<option value="${c.clave}">${c.titulo}</option>`).join("");
  $("#catalogo").onchange = () => pintarCatalogo().catch(mostrarError);
  $("#buscarCat").oninput = () => {
    const texto = $("#buscarCat").value.toLowerCase();
    document.querySelectorAll("#cuerpoCat tr").forEach((tr, i) => {      // la primera fila es la de «agregar»
      if (i > 0) tr.style.display = [...tr.querySelectorAll(".cv")].map((x) => x.value).join(" ").toLowerCase().includes(texto) ? "" : "none";
    });
  };
  $("#probarCorreo").onclick = async () => {
    try { const r = await api("correo_prueba.php", {}); $("#resCorreo").textContent = r.mensaje; $("#resCorreo").className = "ok"; }
    catch (err) { $("#resCorreo").textContent = err.message; $("#resCorreo").className = "err"; }
  };
  await pintarCatalogo();
}

async function pintarCatalogo() {
  const clave = $("#catalogo").value;
  const c = await api("catalogos_admin.php?c=" + clave);
  catalogoActual = { clave, ...c };
  // Un campo de edición según el tipo de columna
  const celda = (col, valor, nuevo) => {
    if (col.tipo === "bool") return `<input type="checkbox" class="cv" data-col="${col.n}"${+valor ? " checked" : ""} style="width:auto">`;
    if (col.tipo === "enum") return `<select class="cv" data-col="${col.n}">${col.req ? "" : '<option value="">—</option>'}${opciones(col.valores, valor)}</select>`;
    if (col.tipo === "fk") return `<select class="cv" data-col="${col.n}"><option value="">—</option>${col.opciones.map((o) => `<option value="${o.id}"${String(o.id) === String(valor) ? " selected" : ""}>${o.nombre}</option>`).join("")}</select>`;
    const tipo = col.tipo === "fecha" ? "date" : col.tipo === "entero" ? "number" : "text";
    const letras = col.tipo === "texto" || col.tipo === "abrev" ? " data-letras" : "";
    const bloqueado = col.solo_alta && !nuevo ? " disabled" : "";           // estas columnas no se cambian después de crear
    const minimo = tipo === "date" && nuevo ? ` min="${hoy()}" title="No se permiten fechas pasadas"` : "";   // un registro nuevo no puede llevar fecha pasada
    return `<input class="cv" data-col="${col.n}" type="${tipo}" value="${valor == null ? "" : valor}" maxlength="${col.max || 200}"${letras}${bloqueado}${minimo}>`;
  };
  const fila = (f, nuevo) => `<tr data-id="${f ? f.id : ""}">${c.columnas.map((col) => `<td>${celda(col, f ? f[col.n] : (col.tipo === "bool" ? 1 : ""), nuevo)}</td>`).join("")}
    <td class="acc">${nuevo ? `<button class="btn" data-cat="crear" title="Agrega este registro al catálogo">+ Agregar</button>` : `<button type="button" class="ba editar" data-cat="editar" title="Guarda los cambios de esta fila">Guardar cambios</button><button type="button" class="ba eliminar" data-cat="eliminar" title="Elimina este registro del catálogo">Eliminar</button>`}</td></tr>`;
  $("#zonaCatalogo").innerHTML = `<div class="err" id="errorCat"></div><table><thead><tr>${c.columnas.map((col) => `<th>${col.e}</th>`).join("")}<th>Acciones</th></tr></thead>
    <tbody id="cuerpoCat">${fila(null, true)}${c.filas.map((f) => fila(f, false)).join("")}</tbody></table>`;
  $("#cuerpoCat").onclick = accionCatalogo;
}

async function accionCatalogo(e) {
  const accion = e.target.dataset.cat;
  if (!accion) return;
  e.preventDefault();
  const tr = e.target.closest("tr");
  const valores = {};
  tr.querySelectorAll(".cv").forEach((i) => { valores[i.dataset.col] = i.type === "checkbox" ? i.checked : i.value; });
  $("#errorCat").textContent = "";
  try {
    if (accion === "crear") {                                   // revisa las reglas de los campos (por ejemplo fechas no pasadas) antes de enviar
      for (const campo of tr.querySelectorAll(".cv")) if (!campo.checkValidity()) { campo.reportValidity(); return; }
    }
    if (accion === "eliminar" && !confirm("¿Eliminar este registro del catálogo?")) return;
    await api("catalogos_admin.php", { catalogo: catalogoActual.clave, accion, id: tr.dataset.id, valores });
    const nombreCat = $("#catalogo").selectedOptions[0].textContent;
    if (accion === "crear") aviso(`Registro agregado con éxito al catálogo «${nombreCat}».`);
    else if (accion === "editar") aviso("Cambios guardados con éxito.");
    else aviso("Registro eliminado del catálogo.");
    if (accion !== "editar") await pintarCatalogo();
  } catch (err) { $("#errorCat").textContent = err.message; }
}

// ----- Mi usuario: cada persona edita solo su propia cuenta (usuario, nombre, correo, contraseña) o la elimina -----
const iniciales = (nombre) => { const p = nombre.trim().split(/\s+/); return (p[0][0] + (p.length > 1 ? p[p.length - 1][0] : "")).toUpperCase(); };

async function vPerfil() {
  const u = await api("perfil.php");
  $("#main").innerHTML = `<h1>Mi usuario</h1><p class="sub">Solo puedes ver y editar tu propia cuenta.</p>
    <div class="form"><div>
      <div class="card" id="formDatos"><h3>Mis datos</h3>
        <div class="row2"><div class="fg"><label>Nombre de usuario</label><input id="usuario" value="${u.usuario}" required maxlength="20" pattern="${PATRON.usuario}" title="4 a 20 caracteres: minúsculas sin acentos, números, punto, guion o guion bajo"></div>
          <div class="fg"><label>Nombre completo</label><input id="nombre" value="${u.nombre}" required maxlength="60" data-letras pattern="${PATRON.nombre}" title="Solo letras, espacios, apóstrofo, punto y guion"></div></div>
        <div class="fg"><label>Correo electrónico</label><input id="correo" type="email" value="${u.correo}" required maxlength="150"></div>
        <p class="sub">Rol: ${u.roles} · Último acceso: ${u.ultimo_acceso || "—"}</p>
        <div class="err" id="errorDatos"></div><button class="btn" id="guardarDatos" title="Guarda tu nombre de usuario, nombre y correo">Guardar datos</button></div>
      <div class="card" id="formClave" style="margin-top:14px"><h3>Cambiar contraseña</h3>
        <div class="fg"><label>Contraseña actual</label><input id="actual" type="password" required></div>
        <div class="fg"><label>Nueva contraseña</label><input id="nueva" type="password" required pattern="${PATRON.password}" title="${TEXTO_PASSWORD}"></div>
        <div class="err" id="errorClave"></div><button class="btn" id="cambiar" title="Cambia tu contraseña">Cambiar contraseña</button></div></div>
      <div class="card" id="formEliminar"><h3>Eliminar mi cuenta</h3>
        <p class="sub">Esta acción no se puede deshacer. Si tu cuenta tiene historial en el sistema, quedará dada de baja y ya no podrás entrar.</p>
        <div class="fg"><label>Escribe tu contraseña para confirmar</label><input id="claveEliminar" type="password" required></div>
        <div class="err" id="errorEliminar"></div><button class="btn peligro" id="eliminar" title="Elimina tu cuenta de forma permanente">Eliminar mi cuenta</button></div></div>`;
  $("#usuario").oninput = (e) => { e.target.value = e.target.value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9._-]/g, ""); };
  $("#nombre").onchange = (e) => { e.target.value = normalizaNombre(e.target.value); };
  $("#guardarDatos").onclick = async () => {
    if (!valido("#formDatos")) return;
    try {
      const r = await api("perfil.php", { accion: "datos", usuario: $("#usuario").value, nombre: $("#nombre").value, correo: $("#correo").value });
      S.nombre = r.nombre; S.ini = iniciales(r.nombre); pintarUsuario();
      alert("Datos actualizados.");
    } catch (err) { $("#errorDatos").textContent = err.message; }
  };
  $("#cambiar").onclick = async () => {
    if (!valido("#formClave")) return;
    try { await api("perfil.php", { accion: "password", actual: $("#actual").value, nueva: $("#nueva").value }); alert("Contraseña actualizada."); $("#actual").value = $("#nueva").value = ""; }
    catch (err) { $("#errorClave").textContent = err.message; }
  };
  $("#eliminar").onclick = async () => {
    if (!valido("#formEliminar")) return;
    if (!confirm("¿Seguro que quieres eliminar tu cuenta? No se puede deshacer.")) return;
    try {
      const r = await api("perfil.php", { accion: "eliminar", actual: $("#claveEliminar").value });
      alert(r.eliminada ? "Tu cuenta fue eliminada." : "Tu cuenta tiene historial y quedó dada de baja.");
      location.replace("index.php");
    } catch (err) { $("#errorEliminar").textContent = err.message; }
  };
}

// ----- Convocatorias: cada convocatoria es para UNA plaza, elegida del catálogo de tipos de plaza -----
const CLASE_CONV = { "Borrador": "Licencia", "En autorización": "Revision", "Autorizada": "Vigente", "Publicada": "Libre", "En dictaminación": "Revision", "Cerrada": "Cancelada", "Cancelada": "Inactivo" };
const etiquetaConv = (estado) => `<span class="b ${CLASE_CONV[estado] || ""}">${estado}</span>`;

async function vConvocatorias() {
  const filas = await api("convocatorias.php");
  const gestiona = [RH, ADMIN].includes(S.rol);
  const PUEDEN_BAJA = ["Borrador", "En autorización", "Autorizada", "Publicada"];
  const FILTROS = [["Todas", "Todas"], ["Borrador", "Borrador"], ["En autorización", "En autorización"], ["Autorizada", "Autorizada"], ["Publicada", "Publicada"], ["Cerrada", "Cerrada"], ["Cancelada", "Baja"]];
  let estado = "Todas";
  const marcadas = new Set();
  $("#main").innerHTML = `<div class="head"><div><h1>Convocatorias</h1><p class="sub">Cada convocatoria es para una plaza del inventario.</p></div>
      ${gestiona ? `<button class="btn" title="Crea una convocatoria con plazas libres" onclick="location.hash='#/convocatorianueva'">+ Nueva convocatoria</button>` : ""}</div>
    <div class="tools"><b>Estado:</b>${FILTROS.map(([v, txt], i) => `<label class="radio" title="${v === "Cancelada" ? "Convocatorias dadas de baja: desde aquí puedes restaurarlas o eliminarlas definitivamente" : "Mostrar solo las convocatorias " + txt}"><input type="radio" name="fEstado" value="${v}"${i === 0 ? " checked" : ""}> ${txt}</label>`).join("")}</div>
    <div id="barraSel"></div>
    <table><thead><tr>${gestiona ? `<th style="width:34px"><input type="checkbox" id="todas" title="Seleccionar todas las convocatorias que se ven"></th>` : ""}<th>Folio</th><th>Plaza</th><th>Modalidad</th><th>Personal</th><th>Estado</th><th>Publicación</th><th>Vigencia hasta</th><th>Acciones</th></tr></thead><tbody id="cuerpo"></tbody></table>`;

  const visibles = () => filas.filter((c) => estado === "Todas" || c.estado === estado);
  const botonesFila = (c) => `<a href="#/convocatoria?id=${c.id}" class="ba abrir" title="Ver el detalle de la convocatoria">Abrir</a>` + (!gestiona ? "" :
    c.estado === "Cancelada"
      ? `<button type="button" class="ba restaurar" data-cv="restaurar" data-id="${c.id}" title="Vuelve a Borrador y aparta de nuevo su plaza (si sigue libre)">Restaurar</button><button type="button" class="ba eliminar" data-cv="eliminar" data-id="${c.id}" title="Borra la convocatoria para siempre. No se puede deshacer">Eliminar definitivamente</button>`
      : (PUEDEN_BAJA.includes(c.estado) ? `<button type="button" class="ba baja" data-cv="cancelar" data-id="${c.id}" title="Da de baja la convocatoria; su plaza vuelve al inventario como Libre">Dar de baja</button>` : "")
        + (["Borrador", "Cerrada"].includes(c.estado) ? `<button type="button" class="ba eliminar" data-cv="eliminar" data-id="${c.id}" title="Borra la convocatoria para siempre. No se puede deshacer">Eliminar</button>` : ""));
  const pintar = () => {
    const lista = visibles();
    $("#cuerpo").innerHTML = lista.map((c) => `<tr>${gestiona ? `<td><input type="checkbox" class="sel" data-id="${c.id}"${marcadas.has(String(c.id)) ? " checked" : ""} title="Seleccionar esta convocatoria"></td>` : ""}<td><b>${c.folio}</b></td><td>${c.plaza || "—"}</td><td>${c.modalidad}</td><td>${c.tipo}</td><td>${etiquetaConv(c.estado)}</td><td>${c.publicacion || "—"}</td><td>${c.vigencia_fin || "—"}</td>
      <td class="acc">${botonesFila(c)}</td></tr>`).join("")
      || vacio(gestiona ? 9 : 8, estado === "Todas" ? (gestiona ? "Aún no hay convocatorias. Crea la primera con «Nueva convocatoria»." : "No hay convocatorias publicadas.") : "No hay convocatorias en este estado.");
    if (gestiona) { $("#todas").checked = lista.length > 0 && lista.every((c) => marcadas.has(String(c.id))); pintarBarra(); }
  };
  const pintarBarra = () => {
    const n = marcadas.size;
    $("#barraSel").innerHTML = n ? `<div class="barra"><b>${n} seleccionada(s)</b>
      <button type="button" class="ba baja" data-op="cancelar" title="Da de baja las convocatorias seleccionadas; sus plazas vuelven a quedar libres">Dar de baja</button>
      <button type="button" class="ba restaurar" data-op="restaurar" title="Restaura las seleccionadas que están dadas de baja">Restaurar</button>
      <button type="button" class="ba eliminar" data-op="eliminar" title="Borra para siempre las seleccionadas (Borrador, Baja o Cerrada)">Eliminar definitivamente</button>
      <button type="button" class="ba" style="color:#44546a" data-op="limpiar">Quitar selección</button></div>` : "";
  };
  const ejecutar = async (op, ids) => {
    const texto = { cancelar: `dar de baja ${ids.length} convocatoria(s)`, restaurar: `restaurar ${ids.length} convocatoria(s)`, eliminar: `ELIMINAR definitivamente ${ids.length} convocatoria(s)` }[op];
    const nota = { cancelar: "\nSus plazas volverán al inventario como Libres. Podrás restaurarlas desde el filtro «Baja».", restaurar: "\nVolverán a Borrador y sus plazas se apartarán de nuevo (solo si siguen libres).", eliminar: "\nNo se puede deshacer." }[op];
    if (!confirm(`¿Seguro que quieres ${texto}?${nota}`)) return;
    try {
      const r = await api("convocatorias.php", { accion: "masiva", operacion: op, ids });
      marcadas.clear();
      if (r.errores.length) alert(`Se procesaron ${r.hechas} convocatoria(s).\n\nNo se pudieron procesar:\n` + r.errores.join("\n"));
      else aviso(`Listo: ${r.hechas} convocatoria(s) ${{ cancelar: "dadas de baja", restaurar: "restauradas (ahora en Borrador)", eliminar: "eliminadas" }[op]}.`);
      vConvocatorias().catch(mostrarError);
    } catch (err) { alert(err.message); }
  };
  document.querySelectorAll("input[name=fEstado]").forEach((r) => (r.onchange = () => { estado = r.value; pintar(); }));
  if (gestiona) $("#todas").onchange = (e) => { visibles().forEach((c) => (e.target.checked ? marcadas.add(String(c.id)) : marcadas.delete(String(c.id)))); pintar(); };
  $("#main").onclick = (e) => {
    const sel = e.target.closest("input.sel");
    if (sel) { sel.checked ? marcadas.add(sel.dataset.id) : marcadas.delete(sel.dataset.id); $("#todas").checked = visibles().every((c) => marcadas.has(String(c.id))); return pintarBarra(); }
    const fila = e.target.closest("button[data-cv]");
    if (fila) return ejecutar(fila.dataset.cv, [+fila.dataset.id]);
    const masivo = e.target.closest("button[data-op]");
    if (!masivo) return;
    if (masivo.dataset.op === "limpiar") { marcadas.clear(); return pintar(); }
    ejecutar(masivo.dataset.op, [...marcadas].map(Number));
  };
  pintar();
}

// Campos que comparten la pantalla de crear y la de editar una convocatoria. El lugar sale del catálogo: estado y municipio.
function camposConvocatoria(areas, entidades, v = {}) {
  return `<div class="row2"><div class="fg"><label>Lugar: estado (catálogo)</label><select id="lugarEntidad" required><option value="">Selecciona...</option>${entidades.filter((e) => e.clave !== "NE").map((e) => `<option value="${e.id_entidad}">${e.nombre}</option>`).join("")}</select></div>
      <div class="fg"><label>Lugar: municipio (catálogo)</label><select id="lugarMunicipio"></select></div></div>
    <div class="row2"><div class="fg" id="bloqueArea"><label>Área de conocimiento (solo personal docente)</label><select id="area"><option value="">—</option>${areas.map((a) => `<option value="${a.id}"${String(a.id) === String(v.id_area) ? " selected" : ""}>${a.nombre}</option>`).join("")}</select></div>
      <div class="fg"><label>Periodo de contratación (meses)</label><input id="meses" type="number" min="1" max="12" step="1" value="${v.meses || 6}" required></div></div>
    <div class="fg"><label>Horario de labores</label><input id="horario" maxlength="120" placeholder="Ej. Lunes a viernes de 8:00 a 14:00" value="${v.horario || ""}"></div>
    <div class="fg"><label>Perfil profesional requerido</label><textarea id="perfil" rows="3" maxlength="1000" placeholder="Carreras afines al área de conocimiento">${v.perfil || ""}</textarea></div>`;
}

// Llena los selectores de lugar: por defecto el estado del Instituto (Quintana Roo); el municipio depende del estado elegido
async function iniciarLugar(entidades, idEntidad, idMunicipio) {
  const defecto = (entidades.find((e) => e.clave === "QR") || {}).id_entidad;
  const ent = idEntidad || defecto || "";
  $("#lugarEntidad").value = ent;
  const pintar = async (idE, idM) => {
    const lista = idE ? await api("catalogos.php?t=municipios&entidad=" + idE) : [];
    $("#lugarMunicipio").innerHTML = lista.length
      ? `<option value="">Selecciona el municipio...</option>` + lista.map((m) => `<option value="${m.id}"${String(m.id) === String(idM) ? " selected" : ""}>${m.nombre}</option>`).join("")
      : `<option value="">${idE ? "Sin municipios cargados para este estado" : "Primero elige el estado"}</option>`;
    $("#lugarMunicipio").required = lista.length > 0;
  };
  $("#lugarEntidad").onchange = (e) => pintar(e.target.value, "").catch(mostrarError);
  await pintar(ent, idMunicipio);
}

async function vConvocatoriaNueva() {
  const [disponibles, areas, entidades] = await Promise.all([api("catalogos.php?t=disponibles"), api("catalogos.php?t=areas"), api("catalogos.php?t=entidades")]);
  $("#main").innerHTML = `<h1>Nueva convocatoria</h1><p class="sub">Elige el tipo de plaza del catálogo. Se crea una convocatoria por cada plaza (en Borrador) y la plaza queda apartada.</p>
    <div class="form"><div class="card" id="formConv">
      <div class="fg"><label>Modalidad</label>
        <label class="radio"><input type="radio" name="modalidad" value="Abierta" checked> Abierta (ingreso)</label>
        <label class="radio"><input type="radio" name="modalidad" value="Cerrada"> Cerrada (promoción, compactación y regularización)</label></div>
      <div class="fg"><label>Tipo de personal</label>
        <label class="radio"><input type="radio" name="tipoPersonal" value="Docente" checked> Docente</label>
        <label class="radio"><input type="radio" name="tipoPersonal" value="No Docente"> No docente</label></div>
      <div class="row2"><div class="fg"><label>Tipo de plaza a convocar (catálogo)</label><select id="tipoPlaza" required></select></div>
        <div class="fg"><label>Cantidad de convocatorias</label><input id="cantidad" type="number" min="1" step="1" value="1" required></div></div>
      ${camposConvocatoria(areas, entidades)}
      <div id="areasIndividuales"></div>
      <div class="err" id="error"></div>
      <p><button class="btn sec" onclick="history.back()">Cancelar</button> <button class="btn" id="crear" title="Crea el registro con los datos capturados">Crear convocatoria</button></p></div>
      <div class="card"><b>Cómo funciona</b><p class="sub">Cada convocatoria lleva una sola plaza. Si pides 3 convocatorias del mismo tipo de plaza se crean 3, cada una con su folio. Antes de enviarla a autorización deben estar completos los datos mínimos.</p></div></div>`;
  await iniciarLugar(entidades);
  const tipo = () => document.querySelector('input[name="tipoPersonal"]:checked').value;
  const pintar = () => {
    const lista = disponibles.map((x, i) => ({ x, i })).filter((o) => o.x.grupo === tipo());
    $("#tipoPlaza").innerHTML = `<option value="">${lista.length ? "Selecciona..." : "No hay plazas libres de este tipo"}</option>` +
      lista.map(({ x, i }) => `<option value="${i}">${x.clave_categoria} · ${x.horas} h · código ${x.codigo_movimiento} — ${oracion(x.categoria)} (${x.disponibles} disponible${x.disponibles > 1 ? "s" : ""})</option>`).join("");
  };
  pintar();
  // Área de conocimiento: solo en personal docente. Si se crean varias convocatorias, se elige un área por cada una.
  const actualizarAreas = () => {
    const docente = tipo() === "Docente", n = Math.min(+$("#cantidad").value || 1, 50);
    $("#bloqueArea").style.display = docente && n <= 1 ? "" : "none";
    $("#areasIndividuales").innerHTML = docente && n > 1 ? `<div class="fg"><label>Área de conocimiento de cada convocatoria</label>${Array.from({ length: n }, (_, i) =>
      `<div class="row2"><span>Convocatoria ${i + 1}</span><select class="areaIndividual"><option value="">—</option>${areas.map((a) => `<option value="${a.id}">${a.nombre}</option>`).join("")}</select></div>`).join("")}</div>` : "";
  };
  document.querySelectorAll('input[name="tipoPersonal"]').forEach((r) => { r.onchange = () => { pintar(); actualizarAreas(); }; });
  $("#cantidad").oninput = actualizarAreas;
  actualizarAreas();
  $("#tipoPlaza").onchange = () => { const x = disponibles[$("#tipoPlaza").value]; $("#cantidad").max = x ? x.disponibles : ""; };
  $("#crear").onclick = async () => {
    if (!valido("#formConv")) return;
    const x = disponibles[$("#tipoPlaza").value];
    try {
      const r = await api("convocatorias.php", { accion: "crear", modalidad: document.querySelector('input[name="modalidad"]:checked').value, tipo: tipo(), clave_categoria: x.clave_categoria, horas: x.horas, codigo: x.codigo_movimiento,
        cantidad: $("#cantidad").value, id_entidad: $("#lugarEntidad").value, id_municipio: $("#lugarMunicipio").value, id_area: $("#area").value, horario: $("#horario").value, meses: $("#meses").value, perfil: $("#perfil").value });
      alert("Convocatorias creadas: " + r.creadas.map((c) => c.folio).join(", "));
      location.hash = r.creadas.length === 1 ? "#/convocatoria?id=" + r.creadas[0].id : "#/convocatorias";
    } catch (err) { $("#error").textContent = err.message; }
  };
}

// Editar una convocatoria en Borrador
async function vConvocatoriaEditar() {
  const id = parametro("id");
  const [c, areas, entidades] = await Promise.all([api("convocatorias.php?id=" + id), api("catalogos.php?t=areas"), api("catalogos.php?t=entidades")]);
  const p = c.plazas[0] || {};
  $("#main").innerHTML = `<h1>Editar convocatoria ${c.folio}</h1><p class="sub">${c.modalidad} · Personal ${c.tipo} · Plaza ${p.clave || "—"}</p>
    <div class="card" id="formConv" style="max-width:780px">${camposConvocatoria(areas, entidades, { id_area: p.id_area, horario: p.horario, meses: p.meses, perfil: p.perfil })}
      <div class="err" id="error"></div><button class="btn sec" onclick="history.back()">Cancelar</button> <button class="btn" id="guardar" title="Guarda la información capturada">Guardar cambios</button></div>`;
  await iniciarLugar(entidades, c.id_entidad, c.id_municipio);
  if (c.tipo === "No Docente") $("#bloqueArea").style.display = "none";   // no hay áreas de conocimiento en no docente
  $("#guardar").onclick = async () => {
    if (!valido("#formConv")) return;
    try { await api("convocatorias.php", { accion: "editar", id: c.id, id_entidad: $("#lugarEntidad").value, id_municipio: $("#lugarMunicipio").value, id_area: $("#area").value, horario: $("#horario").value, meses: $("#meses").value, perfil: $("#perfil").value }); location.hash = "#/convocatoria?id=" + c.id; }
    catch (err) { $("#error").textContent = err.message; }
  };
}

// Ficha: datos, datos mínimos, fechas y botones según el estado y tu rol
async function vConvocatoria() {
  const id = parametro("id");
  const c = await api("convocatorias.php?id=" + id);
  const textoAccion = (e) => (e === "Borrador" && c.estado === "Cancelada" ? "Restaurar convocatoria" : TEXTO_ACCION[e] || e);
  const TEXTO_ACCION = { "En autorización": "Enviar a autorización", "Autorizada": "Autorizar", "Borrador": "Regresar a borrador", "Publicada": "Publicar", "Cerrada": "Cerrar convocatoria", "Cancelada": "Cancelar convocatoria" };
  const p = c.plazas[0] || {};
  const avisoMinimos = ["Borrador", "En autorización", "Autorizada"].includes(c.estado)
    ? (c.faltantes.length ? `<div class="barra" style="background:#fff3cd"><b>Datos mínimos pendientes:</b> ${c.faltantes.join(", ")}.</div>` : `<div class="barra"><b>Datos mínimos completos</b> — lista para continuar.</div>`) : "";
  $("#main").innerHTML = `<div class="head"><div><h1>Convocatoria ${c.folio}</h1><p class="sub">${c.modalidad} · Personal ${c.tipo} · ${etiquetaConv(c.estado)}${c.publicacion ? " · Publicada el " + c.publicacion : ""}</p></div>
      <div><a class="btn sec" href="api/convocatoria_imprimir.php?id=${c.id}" target="_blank">Ver / imprimir documento</a> <button class="btn sec" onclick="location.hash='#/convocatorias'">Volver</button></div></div>
    ${avisoMinimos}
    <div class="barra" id="acciones">${c.acciones.map((e) => `<button class="btn${e === "Cancelada" ? " peligro" : ""}" data-estado="${e}"${e === "Borrador" && c.estado === "Cancelada" ? ' title="Vuelve a Borrador y aparta de nuevo la plaza (si sigue libre)"' : ""}>${textoAccion(e)}</button>`).join("")}
      ${c.puede_editar ? `<button class="btn sec" data-editar="1" title="Modifica los datos de la convocatoria">Editar convocatoria</button>` : ""}${c.puede_fechas ? `<button class="btn sec" data-fechas="1" title="Modifica las fechas de los periodos">Editar fechas</button>` : ""}
      ${c.puede_eliminar ? `<button type="button" class="ba eliminar" data-eliminar="1" title="Borra la convocatoria para siempre. No se puede deshacer">Eliminar definitivamente</button>` : ""}${!c.acciones.length && !c.puede_eliminar && !c.puede_editar ? "<span class='mut'>No tienes acciones disponibles en este estado.</span>" : ""}</div>
    <h3>Plaza convocada</h3>
    <table><thead><tr><th>Clave presupuestal</th><th>Categoría</th><th>Horas</th><th>Código</th><th>Salario mensual (concepto 07)</th><th>Área</th><th>Horario</th></tr></thead><tbody>
      <tr><td><b>${p.clave || "—"}</b></td><td>${oracion(p.categoria || "")}</td><td>${p.horas || ""}</td><td>${p.codigo || ""}</td><td>${p.salario ? dinero(p.salario) : "—"}</td><td>${p.area || "—"}</td><td>${p.horario || "—"}</td></tr></tbody></table>
    <h3 style="margin-top:22px">Fechas del proceso</h3>
    <table><thead><tr><th>Etapa</th><th>Inicio</th><th>Fin</th></tr></thead><tbody>
      ${c.periodos.map((x) => `<tr><td>${x.nombre}</td><td>${x.inicio}</td><td>${x.fin}</td></tr>`).join("") || vacio(3, "Las fechas se calculan automáticamente al publicar la convocatoria.")}</tbody></table>`;

  // Pide la fecha de publicación y, si se quiere, los días de dictaminación (15 a 30)
  const pedirFechas = () => {
    const fecha = prompt("Fecha de publicación (AAAA-MM-DD):", c.publicacion_iso || hoy());
    if (!fecha) return null;
    const dias = prompt("Días de dictaminación (de 15 a 30). Déjalo vacío para usar el mínimo (15):", "");
    return dias === null ? null : { fecha, dias };
  };
  $("#acciones").onclick = async (e) => {
    const d = e.target.dataset;
    try {
      if (d.editar) { location.hash = "#/convocatoriaeditar?id=" + c.id; return; }
      if (d.eliminar) {
        if (!confirm("¿Eliminar esta convocatoria? No se puede deshacer.")) return;
        await api("convocatorias.php", { accion: "eliminar", id: c.id });
        aviso(`Convocatoria ${c.folio} eliminada.`);
        location.hash = "#/convocatorias";
        return;
      }
      if (d.fechas) {
        const f = pedirFechas(); if (!f) return;
        await api("convocatorias.php", { accion: "fechas", id: c.id, fecha_publicacion: f.fecha, dias_dictaminacion: f.dias });
      } else if (d.estado) {
        let f = { fecha: null, dias: "" };
        if (d.estado === "Publicada") { f = pedirFechas(); if (!f) return; }
        else if (!confirm(`¿${textoAccion(d.estado)}?`)) return;
        await api("convocatorias.php", { accion: "estado", id: c.id, estado: d.estado, fecha_publicacion: f.fecha, dias_dictaminacion: f.dias });
        aviso(d.estado === "Cancelada" ? "Convocatoria dada de baja. Puedes restaurarla o eliminarla definitivamente." : d.estado === "Borrador" && c.estado === "Cancelada" ? "Convocatoria restaurada: quedó en Borrador." : "Estado actualizado con éxito.");
      } else return;
      vConvocatoria().catch(mostrarError);
    } catch (err) { alert(err.message); }
  };
}

/* ---------- 4. ARRANQUE ---------- */
const RUTAS = {
  inicio: () => vInventario("Panel de Plazas", "Consulta la disponibilidad y da seguimiento a los movimientos de personal."),
  inventario: vInventarioGeneral,
  plaza: vPlazaNueva, asignar: vAsignar, tabuladores: () => vTabulador(),
  personal: vPersonal, personalnuevo: vPersonalForm, personaleditar: vPersonalForm, sfp: vSfp, importar: vImportar,
  usuarios: vUsuarios, ajustes: vAjustes, perfil: vPerfil,
  convocatorias: vConvocatorias, convocatorianueva: vConvocatoriaNueva, convocatoria: vConvocatoria, convocatoriaeditar: vConvocatoriaEditar, tabuladoreditar: vTabuladorEditar,
  evaluaciones: () => pendiente("Evaluaciones", "Se habilitará con las postulaciones de las convocatorias: ahí se registran los candidatos reales a evaluar."),
};

function router() {
  const ruta = rutaActual();
  pintarMenuLateral();
  pintarRegreso(ruta);
  if (!permitido(ruta)) { location.hash = "#/inicio"; return; }
  Promise.resolve((RUTAS[ruta] || (() => pendiente("No encontrado", "")))()).catch(mostrarError);
}

// Cerrar sesión (desde el menú lateral o el menú de usuario) y cierre del menú desplegable
document.addEventListener("click", (e) => {
  if (e.target.id === "salir" || e.target.id === "salir2") {
    e.preventDefault();
    api("logout.php", {}).finally(() => location.replace("index.php"));
  }
  const menu = $("#ddUsuario");
  if (menu) menu.classList.remove("on");
});
// Buscador de la barra superior: Enter abre el inventario ya filtrado
document.addEventListener("keydown", (e) => {
  if (e.key === "Enter" && e.target.id === "buscador") {
    busquedaGlobal = e.target.value.trim();
    if (rutaActual() === "inventario") router(); else location.hash = "#/inventario";
  }
});
addEventListener("hashchange", () => S && router());
addEventListener("pageshow", (e) => { if (e.persisted) location.reload(); });   // evita ver el sistema con "Atrás" tras cerrar sesión

// Primero se valida la sesión en el servidor; solo entonces se pinta el sistema
api("sesion.php").then((sesion) => { S = sesion; pintarUsuario(); router(); }).catch(() => location.replace("index.php"));
