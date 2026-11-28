// La muestra usa resultados del caso de control ya calculados.
// En Blade se reciben las mismas series desde la corrida calculada en PHP.
const escenarios = {
  base: { vpn: [228.31, 175.85], texto: 'Con la merma prevista, el GF230 supera al GF300 por $52.46 de valor presente.' },
  menor: { vpn: [-161.00, -256.72], texto: 'Con un beneficio 20 % menor, continuar supera a ambos congeladores. La alternativa con instrumentos sigue pendiente.' }
};
const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
const barras = document.querySelectorAll('.fill');
function mostrarEscenario(clave) {
  const datos = escenarios[clave];
  datos.vpn.forEach((valor, i) => {
    const sufijo = ['a', 'b'][i];
    document.querySelector('#valor-' + sufijo).textContent = usd.format(valor);
    document.querySelector('#graf-' + sufijo).textContent = usd.format(valor);
    barras[i].style.setProperty('--w', Math.abs(valor) / 560 * 100 + '%');
    barras[i].classList.toggle('negativa', valor < 0);
  });
  document.querySelector('#conclusion').textContent = datos.texto;
}
document.querySelectorAll('input[name="merma"]').forEach(control =>
  control.addEventListener('change', () => mostrarEscenario(control.value))
);
const fotos = [
  ['sala-principal.jpeg', 'Mostrador y columnas terracota de la sala principal', 'Sala principal · GEM, p. 124'],
  ['sala-secundaria.jpeg', 'Mesas y sillas verdes de la sala secundaria', 'Sala secundaria · GEM, p. 124'],
  ['mostrador.jpeg', 'Vitrinas y mesas térmicas de atención al cliente', 'Zona de atención · GEM, p. 125']
];
let indice = 0;
document.querySelector('#siguiente').addEventListener('click', () => {
  indice = (indice + 1) % fotos.length;
  const foto = document.querySelector('#foto');
  [foto.src, foto.alt, document.querySelector('#leyenda').textContent] = fotos[indice];
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches)
    foto.animate([{opacity: .65}, {opacity: 1}], { duration: 220 });
});
