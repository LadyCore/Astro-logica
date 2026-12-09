# Plantillas PDF

## Runtime (chart embed)

PDF page 3 needs a FreeAstroAPI chart SVG **and** a host that can stamp it.

Required on every environment (see root `README.md` + `php scripts/doctor-pdf.php`):

- **`php-xml`** so `xml_parser_create` exists (TCPDF ImageSVG fallback)
- and/or **`librsvg2-bin`** (`rsvg-convert`) / **pymupdf** / **php-imagick**

Without these, downloads fail with an explicit deps message instead of a chartless PDF.

## Carta Natal (Canva)

Archivo activo:

```text
storage/templates/reporte-cn.pdf
```

Estructura esperada del export **REPORTE CN .pdf**:
1. Portada Canva (intacta, sin overlays)
2. Intro “Tu Carta Natal” (intacta)
3–4. Marcos en blanco para datos / gráfico / interpretación

Orden del PDF generado (páginas 1–2 = Canva intacto, sin overlays):
1–2 Canva · **3 Gráfico + datos** · **4 Interpretación + contacto**  
Footer de slogan solo en hojas de contenido (3+).

Si re-exportás desde Canva, reemplazá este archivo y, si hace falta, retocá
coordenadas en `config/natal_report.php` (mm desde la esquina superior izquierda).

## Revolución Solar (Canva)

Archivo activo:

```text
storage/templates/revolucion-solar.pdf
```

Estructura esperada del export **REVOLUCIÓN SOLAR.pdf** (mismos criterios que natal):
1. Portada Canva (intacta, sin overlays)
2. Intro “Tu Revolución Solar” (intacta)
3–4. Marcos en blanco para datos / gráfico / interpretación

Orden del PDF generado (páginas 1–2 = Canva intacto, sin overlays):
1–2 Canva · **3 Gráfico + datos (+ año de revolución)** · **4 Interpretación + contacto**  
Footer de slogan solo en hojas de contenido (3+):
`Con los Pies en la Tierra y el Corazón en las Estrellas`.

Si re-exportás desde Canva, reemplazá este archivo y, si hace falta, retocá
coordenadas en `config/solar_report.php`.

## Tránsitos (Canva)

Archivo activo:

```text
storage/templates/transitos.pdf
```

Estructura esperada del export **TRANSITOS.pdf** (mismos criterios que natal):
1. Portada Canva (intacta, sin overlays)
2. Intro “Tus Tránsitos Astrales” (intacta)
3–4. Marcos en blanco para datos / gráfico / interpretación

Orden del PDF generado (páginas 1–2 = Canva intacto, sin overlays):
1–2 Canva · **3 Gráfico + datos (+ momento del tránsito)** · **4 Interpretación + contacto**  
Footer de slogan solo en hojas de contenido (3+):
`Con los Pies en la Tierra y el Corazón en las Estrellas`.

Si re-exportás desde Canva, reemplazá este archivo y, si hace falta, retocá
coordenadas en `config/transit_report.php`.

## Sinastría (Canva)

Archivo activo:

```text
storage/templates/sinastria.pdf
```

Estructura esperada del export **SINASTRÍA.pdf** (mismos criterios que natal):
1. Portada Canva (intacta, sin overlays)
2. Intro “Alquimia de Almas” (intacta)
3–4. Marcos en blanco para bi-rueda / pareja / aspectos + pulsos

Orden del PDF generado (páginas 1–2 = Canva intacto, sin overlays):
1–2 Canva · **3 Gráfico + datos de ambas personas** · **4 Lectura de la dinámica + contacto**  
Footer de slogan solo en hojas de contenido (3+).

Si re-exportás desde Canva, reemplazá este archivo y, si hace falta, retocá
coordenadas en `config/synastry_report.php`.

## Carta compuesta (Canva)

Archivo activo:

```text
storage/templates/carta-compuesta.pdf
```

Estructura esperada del export **CARTA COMPUESTA.pdf** (mismos criterios que natal):
1. Portada Canva (intacta, sin overlays)
2. Intro “La Constelación del Vínculo” (intacta)
3–4. Marcos en blanco para rueda de puntos medios / pareja / interpretación del lazo

Orden del PDF generado (páginas 1–2 = Canva intacto, sin overlays):
1–2 Canva · **3 Gráfico + datos de ambas personas** · **4 Interpretación del vínculo (Asc→Plutón) + contacto**  
Footer de slogan solo en hojas de contenido (3+).

Si re-exportás desde Canva, reemplazá este archivo y, si hace falta, retocá
coordenadas en `config/composite_report.php`.
