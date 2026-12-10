<?php
/* Contenido inicial de ejemplo. Todo se puede editar o borrar desde el Panel de mando.
 * El Código Penal de ejemplo está marcado como EJEMPLO: sustitúyelo por el del servidor
 * desde Panel de mando › Código Penal › Importar. */

return [
'normativas' => [
  ['Normativa General (OOC)', 'OOC', [
    ['1', 'Antes de empezar', 1, "Este manual recoge cómo trabaja el DOJ en el servidor. Léelo entero antes de tu primer servicio.\n\n> Lo que no esté aquí lo decide la dirección del DOJ."],
    ['1.1', 'Respeto a la normativa del servidor', 2, "La normativa general del servidor está por encima de este manual.\n\n- No se usa información OOC dentro del rol (metagaming).\n- No se fuerza el rol de otros jugadores (powergaming).\n- Las dudas OOC se resuelven por ticket, nunca en mitad de un juicio."],
    ['1.2', 'Actividad mínima', 2, "Cada miembro del DOJ debe fichar al menos **3 servicios por semana**. Las ausencias se avisan en el canal de ausencias de Discord con antelación."],
  ]],
  ['Normativa General (IC)', 'IC', [
    ['2', 'Código de vestimenta', 1, "Todo miembro del DOJ acude a su puesto vestido de forma acorde a sus funciones y con una actitud adecuada."],
    ['2.1', 'Vestimenta en sala', 2, "- Jueces: toga negra sobre traje oscuro.\n- Fiscalía y Defensa: traje completo y corbata o equivalente formal.\n- Pasantes: traje oscuro sin toga."],
    ['2.2', 'Conducta fuera de servicio', 2, "Fuera de servicio sigues representando al DOJ. No se usa el cargo para obtener ventajas personales."],
    ['3', 'Confidencialidad', 1, "Los expedientes, declaraciones y deliberaciones son **confidenciales**. Solo se comparten con las partes del caso y con la dirección del DOJ."],
  ]],
  ['Escala de Rangos', 'IC', [
    ['4', 'Rangos del departamento', 1, "- Pasante: en formación, siempre acompañado.\n- Abogado/a de oficio y Fiscal adjunto/a: llevan casos sencillos.\n- Fiscal y Fiscal Jefe: dirigen la acusación.\n- Juez/a y Juez/a Superior: presiden juicios y firman órdenes.\n- Fiscal General: dirige el departamento."],
  ]],
  ['Procedimiento Judicial', 'IC', [
    ['5', 'Órdenes judiciales', 1, "Las fuerzas del orden solicitan las órdenes por escrito a un juez de guardia."],
    ['5.1', 'Orden de registro', 2, "Para firmarla hacen falta **indicios razonables** de que en el lugar hay pruebas de un delito.\n\n- Se indica la dirección exacta y lo que se busca.\n- Caduca a las 24 horas de firmarse.\n- Sin orden solo se entra en flagrante delito o con permiso del propietario."],
    ['5.2', 'Orden de búsqueda y captura', 2, "Se firma cuando hay pruebas que sitúan a un sujeto en un delito y no ha podido ser detenido. Se registra en el sistema con el número de expediente."],
    ['6', 'Fases del juicio', 1, "Todo juicio sigue el mismo orden:"],
    ['6.1', 'Apertura y lectura de cargos', 2, "El juez abre la sesión, identifica a las partes y la Fiscalía lee los cargos con sus artículos del Código Penal."],
    ['6.2', 'Práctica de la prueba', 2, "Primero presenta pruebas la acusación y después la defensa. Cada parte puede interrogar a los testigos de la otra.\n\n> Una prueba obtenida sin orden válida se declara nula."],
    ['6.3', 'Alegatos y sentencia', 2, "Cada parte expone sus conclusiones en un máximo de 5 minutos. El juez delibera y lee la sentencia con la condena en meses y la multa."],
    ['7', 'Derechos del acusado', 1, "- Derecho a guardar silencio.\n- Derecho a un abogado; si no tiene, se le asigna uno de oficio.\n- Derecho a conocer los cargos antes del juicio.\n- Derecho a un juicio en un plazo razonable."],
  ]],
  ['Términos jurídicos', 'IC', [
    ['', 'Habeas corpus', 1, 'Derecho del detenido a ser llevado ante un juez.'],
    ['', 'In dubio pro reo', 1, 'En caso de duda, se favorece al acusado.'],
    ['', 'Non bis in idem', 1, 'Nadie es juzgado dos veces por los mismos hechos.'],
    ['', 'Prima facie', 1, 'A primera vista, a falta de prueba en contra.'],
    ['', 'Sobreseimiento', 1, 'Archivo del caso por falta de pruebas.'],
    ['', 'Fianza', 1, 'Cantidad para quedar en libertad hasta el juicio.'],
    ['', 'Sentencia firme', 1, 'Sentencia que ya no admite recurso.'],
    ['', 'Desacato', 1, 'Desobediencia o falta de respeto al tribunal.'],
  ]],
],

// EJEMPLO — sustituir por el Código Penal real del servidor.
'articulos' => [
  ['Título I · Delitos contra las personas', '1.1', 'Agresión', 'Golpear o lesionar a otra persona sin arma.', 1500, 10, 'Leve'],
  ['Título I · Delitos contra las personas', '1.2', 'Agresión con arma', 'Lesionar a otra persona usando cualquier tipo de arma.', 4000, 25, 'Grave'],
  ['Título I · Delitos contra las personas', '1.3', 'Secuestro', 'Retener a una persona contra su voluntad.', 8000, 40, 'Grave'],
  ['Título II · Delitos contra la propiedad', '2.1', 'Hurto', 'Apropiarse de bienes ajenos sin violencia.', 1000, 5, 'Leve'],
  ['Título II · Delitos contra la propiedad', '2.2', 'Robo con violencia', 'Apropiarse de bienes ajenos usando violencia o intimidación.', 5000, 30, 'Grave'],
  ['Título III · Delitos contra la Administración de Justicia', '3.1', 'Desacato al tribunal', 'Faltar al respeto o desobedecer al juez en sala.', 2000, 10, 'Leve'],
  ['Título III · Delitos contra la Administración de Justicia', '3.2', 'Falso testimonio', 'Mentir bajo juramento en un procedimiento judicial.', 3500, 20, 'Grave'],
  ['Título IV · Tráfico', '4.1', 'Exceso de velocidad', 'Circular por encima del límite permitido.', 500, 0, 'Leve'],
],

'checklists' => [
  ['Servicio', 'ENTRADA', 'Entrada de servicio', ['Fichar la entrada en la tablet.', 'Ponerse la vestimenta que toca según el cargo.', 'Conectar la radio a la frecuencia del DOJ.', 'Avisar de la entrada por el canal interno.']],
  ['Servicio', 'SALIDA', 'Salida de servicio', ['Cerrar los expedientes abiertos del día.', 'Guardar la documentación en el archivo.', 'Avisar de la salida por el canal interno.', 'Desfichar en la tablet.']],
  ['Juicios', 'JUICIO', 'Presidir un juicio', ['Comprobar que están acusado, Fiscalía y Defensa.', 'Abrir la sesión e identificar a las partes.', 'Pedir a la Fiscalía la lectura de cargos.', 'Dirigir la práctica de la prueba.', 'Escuchar los alegatos finales.', 'Leer la sentencia y registrarla.']],
  ['Órdenes', 'REGISTRO', 'Firmar una orden de registro', ['Leer la solicitud completa del agente.', 'Comprobar que hay indicios razonables.', 'Verificar dirección exacta y objetos buscados.', 'Firmar con fecha y hora (caduca en 24 h).', 'Registrar la orden con su número.']],
  ['Fiscalía', 'ACUSACIÓN', 'Preparar una acusación', ['Revisar el informe policial y las pruebas.', 'Elegir los artículos del Código Penal.', 'Calcular la petición de condena.', 'Citar a los testigos.']],
  ['Defensa', 'DEFENSA', 'Asumir una defensa de oficio', ['Presentarse al acusado y explicarle sus derechos.', 'Pedir acceso al expediente.', 'Revisar la validez de las pruebas y las órdenes.', 'Preparar los alegatos.']],
],

// Los códigos de radio no se usan en el DOJ: los términos jurídicos van en el temario («Términos jurídicos»).
'codigos' => [],

'plantillas' => [
  ['Órdenes', 'Orden de registro', 'Se adjunta al expediente y se envía al agente solicitante.',
   "ORDEN DE REGISTRO Nº {{EXPEDIENTE}}\nFecha: {{FECHA}} · Hora: {{HORA}}\n\nYo, {{RANGO}} {{NOMBRE}} (nº {{PLACA}}), autorizo el registro de:\nDirección: {{Dirección}}\nObjetos buscados: {{Objetos buscados}}\nMotivo: {{Motivo}}\n\nEsta orden caduca a las 24 horas de su firma."],
  ['Órdenes', 'Búsqueda y captura', 'Se registra en el perfil del ciudadano.',
   "BÚSQUEDA Y CAPTURA · Exp. {{EXPEDIENTE}}\nSujeto: {{Nombre del sujeto}}\nDelitos: {{Artículos}}\nFirmado por {{RANGO}} {{NOMBRE}} el {{FECHA}} a las {{HORA}}."],
  ['Juicios', 'Sentencia', 'Se lee en sala y se archiva.',
   "SENTENCIA · Exp. {{EXPEDIENTE}}\n{{FECHA}} · {{HORA}} · {{DESPACHO}}\n\nAcusado: {{Acusado}}\nArtículos: {{Artículos}}\nCondena: {{Meses}} meses y {{Multa}} $ de multa.\n\nJuez/a: {{NOMBRE}} (nº {{PLACA}})"],
  ['Juicios', 'Citación a juicio', 'Se envía al acusado y a los testigos.',
   "CITACIÓN · Exp. {{EXPEDIENTE}}\nSe cita a {{Citado}} el día {{Día del juicio}} en {{DESPACHO}}.\nFirma: {{RANGO}} {{NOMBRE}}"],
],
];
