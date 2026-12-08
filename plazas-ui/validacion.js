/* =====================================================================
   Validación EN VIVO de los campos (la usan el login y el sistema).
   Apenas algo no cumple las reglas del campo (patrón, largo, correo, número, obligatorio...), el campo se marca en rojo
   y se muestra debajo el motivo, mientras se escribe. El servidor vuelve a validar todo al guardar.
   ===================================================================== */

// Marca o limpia un campo según sus reglas
function revisarCampo(campo) {
  if (!campo || !campo.matches || !campo.matches("input, textarea, select")) return;
  if (["checkbox", "radio", "file", "hidden", "button", "submit"].includes(campo.type)) return;
  const bien = campo.checkValidity();
  campo.classList.toggle("invalido", !bien);
  let aviso = campo.nextElementSibling;
  if (!aviso || !aviso.classList.contains("aviso-campo")) aviso = null;
  if (!bien) {
    if (!aviso) { aviso = document.createElement("div"); aviso.className = "aviso-campo"; campo.insertAdjacentElement("afterend", aviso); }
    aviso.textContent = "✖ " + (campo.title || campo.validationMessage);
  } else if (aviso) aviso.remove();
}

// Campos «solo letras» (atributo data-letras): si se escribe un número se borra y se avisa un momento
document.addEventListener("input", (e) => {
  const campo = e.target;
  if (campo.hasAttribute && campo.hasAttribute("data-letras") && /[0-9]/.test(campo.value)) {
    campo.value = campo.value.replace(/[0-9]/g, "");
    campo.classList.add("invalido");
    let aviso = campo.nextElementSibling;
    if (!aviso || !aviso.classList.contains("aviso-campo")) { aviso = document.createElement("div"); aviso.className = "aviso-campo"; campo.insertAdjacentElement("afterend", aviso); }
    aviso.textContent = "✖ Aquí no se permiten números";
    clearTimeout(campo._aviso);
    campo._aviso = setTimeout(() => revisarCampo(campo), 1800);
  }
});

document.addEventListener("input", (e) => { if (!e.target._aviso) revisarCampo(e.target); });
document.addEventListener("change", (e) => revisarCampo(e.target));
document.addEventListener("focusout", (e) => revisarCampo(e.target));
