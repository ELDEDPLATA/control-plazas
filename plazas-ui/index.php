<?php
// Página de acceso. Si ya hay sesión iniciada, manda directo al sistema (así "Atrás" no regresa al login).
require __DIR__ . '/api/auth.php';
if (!empty($_SESSION['uid'])) { header('Location: app.php#/inicio'); exit; }
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Control y Gestión de Plazas · Acceso</title><link rel="stylesheet" href="estilos.css"></head>
<body>
<div class="login">
  <section class="hero">
    <div class="hero-centro">
      <div class="hero-sello">Tecnológico Nacional de México</div>
      <h2 class="hero-titulo">Instituto Tecnológico de Chetumal</h2>
      <p class="hero-lema">Una gestión clara.<br>Una institución más fuerte.</p>
    </div>
  </section>
  <section><div class="card">
    <h1>Bienvenido al sistema</h1><p class="sub">Ingresa con tu cuenta institucional para continuar.</p>
    <div id="bloqueNormal">
    <div class="tabs"><button type="button" id="tabEntrar" class="on" title="Entrar con tu usuario y contraseña">Iniciar sesión</button><button type="button" id="tabRegistro" title="Pide una cuenta nueva; un administrador la validará">Solicitar registro</button></div>

    <!-- Inicio de sesión -->
    <form id="formLogin">
      <div class="fg"><label>Nombre de usuario</label><input id="usuario" placeholder="Ingresa tu usuario" required maxlength="20" autocomplete="username"></div>
      <div class="fg"><label>Contraseña</label><input id="password" type="password" placeholder="Ingresa tu contraseña" required autocomplete="current-password"></div>
      <div class="err" id="errorLogin"></div>
      <p style="text-align:right;margin:6px 0 12px"><a href="#" id="olvido" style="color:#1e4fa8" title="Te enviamos un enlace por correo para crear una contraseña nueva">¿Olvidaste la contraseña?</a></p>
      <button class="btn" style="width:100%">Iniciar sesión</button>
    </form>

    <!-- Solicitud de registro (queda pendiente hasta que un administrador la active) -->
    <form id="formRegistro" style="display:none">
      <p class="sub">Un administrador validará tus permisos de acceso antes de que puedas entrar.</p>
      <div class="fg"><label>Nombre de usuario</label>
        <input id="regUsuario" required maxlength="20" pattern="[a-z0-9._\-]{4,20}" autocomplete="username"
               title="4 a 20 caracteres: minúsculas sin acentos, números, punto, guion o guion bajo"></div>
      <div class="fg"><label>Correo electrónico</label><input id="regCorreo" type="email" required maxlength="150"></div>
      <div class="fg"><label>Contraseña (8 a 72, con letra y número)</label>
        <input id="regPassword" type="password" required pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,72}" title="De 8 a 72 caracteres, con al menos una letra y un número" autocomplete="new-password"></div>
      <div class="err" id="errorRegistro"></div>
      <button class="btn" style="width:100%">Solicitar registro</button>
    </form>
    </div>

    <!-- Recuperar contraseña: paso 1 (pedir el enlace) -->
    <form id="formRecuperar" style="display:none">
      <h3>Recuperar contraseña</h3><p class="sub">Escribe tu usuario o correo. Te enviaremos un enlace a tu correo para crear una contraseña nueva (válido 30 minutos).</p>
      <div class="fg"><label>Usuario o correo</label><input id="recDato" required maxlength="150"></div>
      <div class="err" id="errorRec"></div><div class="ok" id="okRec"></div>
      <button class="btn" style="width:100%">Enviar enlace</button>
      <p style="text-align:center"><a href="#" id="volverRec" style="color:#1e4fa8">Volver al inicio de sesión</a></p>
    </form>

    <!-- Recuperar contraseña: paso 2 (entra con el enlace ?restablecer=...) -->
    <form id="formRestablecer" style="display:none">
      <h3>Crear contraseña nueva</h3>
      <div class="fg"><label>Contraseña nueva (8 a 72, con letra y número)</label><input id="resPassword" type="password" required pattern="(?=.*[A-Za-z])(?=.*[0-9]).{8,72}" title="De 8 a 72 caracteres, con al menos una letra y un número"></div>
      <div class="fg"><label>Repite la contraseña</label><input id="resPassword2" type="password" required></div>
      <div class="err" id="errorRes"></div><button class="btn" style="width:100%">Guardar contraseña</button>
    </form>
  </div></section>
</div>

<script src="validacion.js"></script>
<script>
// Envía datos a la API y devuelve la respuesta; si hay error lanza un mensaje legible.
async function enviar(url, datos) {
  const r = await fetch("api/" + url, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" }, body: JSON.stringify(datos) });
  const json = await r.json().catch(() => ({ error: "Respuesta inválida del servidor (¿Apache, PHP y SQL Server están encendidos?)" }));
  if (!r.ok) throw new Error(json.error || r.status);
  return json;
}
const $ = (id) => document.getElementById(id);

$("formLogin").onsubmit = async (e) => {
  e.preventDefault();
  try {
    await enviar("login.php", { usuario: $("usuario").value, password: $("password").value });
    location.replace("app.php#/inicio");              // replace: el login no queda en el historial
  } catch (err) { $("errorLogin").textContent = err.message; }
};

// Normalización del nombre de usuario mientras se escribe: minúsculas, sin acentos, sin espacios ni símbolos
const limpiarUsuario = (v) => v.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9._-]/g, "");
$("regUsuario").oninput = (e) => { e.target.value = limpiarUsuario(e.target.value); };
$("usuario").oninput = (e) => { e.target.value = limpiarUsuario(e.target.value); };

// El navegador valida los campos antes de ejecutar esta función (required / pattern); el servidor vuelve a validar.
$("formRegistro").onsubmit = async (e) => {
  e.preventDefault();
  try {
    await enviar("login.php", { accion: "registro", usuario: $("regUsuario").value, correo: $("regCorreo").value, password: $("regPassword").value });
    alert("Solicitud enviada. Un administrador validará tu acceso (estatus Pendiente).");
    $("formRegistro").reset();
    $("errorRegistro").textContent = "";
    pestana("entrar");
  } catch (err) { $("errorRegistro").textContent = err.message; }
};

// ---- Recuperar contraseña ----
const mostrar = (cual) => {   // muestra solo uno de los tres bloques: acceso normal, pedir enlace o crear contraseña nueva
  $("bloqueNormal").style.display = cual === "normal" ? "" : "none";
  $("formRecuperar").style.display = cual === "recuperar" ? "" : "none";
  $("formRestablecer").style.display = cual === "restablecer" ? "" : "none";
};
const pestana = (cual) => {   // pestañas: iniciar sesión / solicitar registro (solo se ve un formulario a la vez)
  $("formLogin").style.display = cual === "entrar" ? "" : "none";
  $("formRegistro").style.display = cual === "registro" ? "" : "none";
  $("tabEntrar").classList.toggle("on", cual === "entrar");
  $("tabRegistro").classList.toggle("on", cual === "registro");
};
$("tabEntrar").onclick = () => pestana("entrar");
$("tabRegistro").onclick = () => pestana("registro");
$("olvido").onclick = (e) => { e.preventDefault(); mostrar("recuperar"); };
$("volverRec").onclick = (e) => { e.preventDefault(); mostrar("normal"); };
$("formRecuperar").onsubmit = async (e) => {
  e.preventDefault();
  try { const r = await enviar("login.php", { accion: "recuperar", dato: $("recDato").value }); $("errorRec").textContent = ""; $("okRec").textContent = r.mensaje; }
  catch (err) { $("okRec").textContent = ""; $("errorRec").textContent = err.message; }
};
const token = new URLSearchParams(location.search).get("restablecer");
if (token) mostrar("restablecer");
$("formRestablecer").onsubmit = async (e) => {
  e.preventDefault();
  if ($("resPassword").value !== $("resPassword2").value) return ($("errorRes").textContent = "Las contraseñas no coinciden.");
  try { await enviar("login.php", { accion: "restablecer", token, password: $("resPassword").value }); alert("Contraseña actualizada. Ya puedes iniciar sesión."); location.replace("index.php"); }
  catch (err) { $("errorRes").textContent = err.message; }
};
</script>
</body></html>
