// Proyectos de ejemplo (puedes ampliar)
const proyectos = [
  {
    titulo: "Panes Bea – Web de ventas de comida",
    descripcion: "Marketplace de panes y productos de panadería. Tecnologías: HTML, CSS, JS, API mock.",
    tecnologias: ["HTML", "CSS", "JavaScript"],
    enlace: "https://example.com/proyecto1",
  },
  {
    titulo: "Urban Food – Sistema de pedidos online",
    descripcion: "Interfaz de pedidos con carrito, filtros y respuestas asíncronas.",
    tecnologias: ["HTML", "CSS", "JS", "API"],
    enlace: "https://example.com/proyecto2",
  },
  {
    titulo: "Gestión de Tareas – App de productividad",
    descripcion: "Aplicación simple para crear y gestionar tareas con estado.",
    tecnologias: ["HTML", "JS"],
    enlace: "https://example.com/proyecto3",
  }
];

// Genera una URL de imagen SVG en línea para evitar depender de archivos externos
function crearImgDataURL(titulo) {
  const w = 600, h = 360;
  const svg = `
  <svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}">
    <defs>
      <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
        <stop stop-color="#7cc" offset="0"/>
        <stop stop-color="#58a" offset="1"/>
      </linearGradient>
    </defs>
    <rect width="100%" height="100%" fill="url(#g)"/>
    <text x="50%" y="50%" font-family="Arial, sans-serif" font-size="28" fill="#fff" text-anchor="middle" alignment-baseline="central">
      ${titulo}
    </text>
  </svg>
  `;
  return "data:image/svg+xml;utf8," + encodeURIComponent(svg);
}

function tarjetaProyecto(p) {
  const img = crearImgDataURL(p.titulo);
  const tech = p.tecnologias.map(t => `<span class="tag" aria-label="Tecnología">${t}</span>`).join(" ");
  return `
  <article class="card-proyecto" aria-label="${p.titulo}">
    <img src="${img}" alt="Imagen de ${p.titulo}">
    <div class="card-content">
      <h3>${p.titulo}</h3>
      <p>${p.descripcion}</p>
      <div class="card-tecnologias" aria-label="Tecnologías utilizadas">${tech}</div>
      <a class="btn" href="${p.enlace}" target="_blank" rel="noopener">Ver mas</a>
    </div>
  </article>
  `;
}

document.addEventListener("DOMContentLoaded", () => {
  const grid = document.getElementById("proyectos-grid");
  if (!grid) return;

  proyectos.forEach(p => {
    grid.insertAdjacentHTML("beforeend", tarjetaProyecto(p));
  });
});

// Manejo básico de formulario de contacto
document.addEventListener("submit", (e) => {
  const form = e.target;
  if (form && form.id === "contactForm") {
    e.preventDefault();
    alert("Gracias por tu mensaje. En breve me pondré en contacto.");
    form.reset();
  }
});