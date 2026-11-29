// Nueva orden (CRM): filas de productos, dirección y referencia según el caso
document.addEventListener('DOMContentLoaded', () => {
  const cont = document.getElementById('items-container');

  document.getElementById('add-item').addEventListener('click', () => {
    const fila = cont.firstElementChild.cloneNode(true);
    fila.querySelector('input[type=number]').value = 1;
    fila.querySelector('input[type=text]').value = '';
    cont.appendChild(fila);
  });

  cont.addEventListener('click', e => {
    if (!e.target.classList.contains('remove-item')) return;
    if (cont.children.length > 1) e.target.closest('.item-row').remove();
  });

  const tipo = document.getElementById('tipo');
  const filaDir = document.getElementById('fila-direccion');
  const metodo = document.getElementById('metodo_pago');
  const filaRef = document.getElementById('fila-ref');

  function actualizar() {
    filaDir.style.display = tipo.value === 'Delivery' ? '' : 'none';
    const pideRef = metodo.options[metodo.selectedIndex].dataset.ref === '1';
    filaRef.style.display = pideRef ? '' : 'none';
  }
  tipo.addEventListener('change', actualizar);
  metodo.addEventListener('change', actualizar);
  actualizar();
});
