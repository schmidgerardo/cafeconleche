<?php
function mokka_textos_menu_editorial() {
    $json = <<<'TEXTOS_MENU'
[
  {
    "nombre": "Expresso",
    "descripcion": "Extracción pura y concentrada que resalta la esencia del grano. Se elabora forzando agua caliente a alta presión a través de molienda fina, obteniendo una bebida de cuerpo denso y perfil aromático profundo. Destaca por su característica crema dorada en la superficie, ofreciendo notas intensas y una textura aterciopelada. Dato curioso: La palabra 'espresso' significa 'exprimido' en italiano, haciendo referencia a la alta presión requerida en su preparación.",
    "ingredientes": "18g de café en grano de tueste medio-oscuro (molienda fina), 30ml de agua purificada, 25-30 segundos de extracción"
  },
  {
    "nombre": "Americano",
    "descripcion": "Bebida equilibrada que suaviza la intensidad de la extracción tradicional mediante la adición controlada de agua. Este método respeta los matices aromáticos del grano original, resultando en una taza de cuerpo ligero y acidez brillante. Dato curioso: Se popularizó durante la Segunda Guerra Mundial cuando los soldados estadounidenses en Italia diluían el espresso para imitar el café de filtro de sus hogares.",
    "ingredientes": "18g de extracción de espresso (shot doble), 120ml de agua caliente purificada a 90°C"
  },
  {
    "nombre": "Café con leche",
    "descripcion": "Un clásico reconfortante que fusiona la intensidad de una base pura de café con la fluidez de la leche vaporizada. La técnica de integración logra un equilibrio perfecto donde las notas tostadas del grano se complementan con el dulzor natural de los lácteos. Dato curioso: Vaporizar la leche a la temperatura exacta resalta sus azúcares naturales (lactosa), eliminando la necesidad de añadir endulzantes.",
    "ingredientes": "18g de extracción de espresso, 150ml de leche entera vaporizada a 65°C"
  },
  {
    "nombre": "Café Mocca",
    "descripcion": "Sofisticada integración de sabores tostados y notas de cacao. Se prepara combinando una extracción intensa con salsa de chocolate oscuro, culminando con leche texturizada. En boca, ofrece un perfil redondo y dulzor estructurado. Dato curioso: Debe su nombre a la ciudad portuaria de Moca, en Yemen, que durante siglos fue el principal exportador mundial de granos de café con notas naturalmente achocolatadas.",
    "ingredientes": "18g de extracción de espresso, 30g de salsa de chocolate oscuro, 120ml de leche texturizada, 5g de cacao puro en polvo para decorar"
  },
  {
    "nombre": "Cappuccino",
    "descripcion": "Armonía perfecta estructurada en tres tercios simétricos: extracción intensa, leche vaporizada y una densa corona de espuma elástica. Visualmente destaca por el contraste entre la crema oscura y la espuma inmaculada. Dato curioso: Su nombre proviene de los monjes capuchinos en Italia, ya que el color de la bebida mezclada recordaba exactamente al tono marrón de sus hábitos religiosos.",
    "ingredientes": "18g de extracción de espresso, 60ml de leche texturizada, 60ml de espuma de leche elástica (microespuma densa)"
  },
  {
    "nombre": "Latte Nutella",
    "descripcion": "Experiencia indulgente que eleva la clásica bebida láctea mediante la incorporación de auténtica crema de avellanas. La temperatura de la leche texturizada funde la crema a la perfección, creando una emulsión sedosa de perfil dulce. Dato curioso: La crema de avellanas original fue inventada en la posguerra europea por un pastelero que buscaba rendir su escasa ración de cacao mezclándola con frutos secos locales.",
    "ingredientes": "18g de extracción de espresso, 150ml de leche texturizada a 65°C, 30g de crema de avellanas con cacao (Nutella)"
  },
  {
    "nombre": "Latte Caramelo",
    "descripcion": "Fina composición que entrelaza la suavidad láctea con notas dulces y tostadas. Se elabora emulsionando el líquido con sirope, rematado con una fina capa de microespuma y un hilo de salsa en la superficie. Dato curioso: El proceso químico de caramelizar el azúcar (Reacción de Maillard) a 170°C es lo que genera sus complejos y adictivos aromas a mantequilla dorada y frutos secos.",
    "ingredientes": "18g de extracción de espresso, 150ml de leche texturizada, 15ml de sirope de caramelo, 10g de salsa espesa de caramelo en cobertura"
  },
  {
    "nombre": "Café Bombón",
    "descripcion": "Contraste visual y gustativo estructurado en capas. La densidad del lácteo dulce en la base soporta una infusión pura y concentrada, creando un elegante juego de colores ámbar y marfil que se emulsiona al momento de degustar. Dato curioso: Originario de la costa este española, su perfecta separación de capas en el vaso se debe únicamente a la diferencia de densidades de los ingredientes.",
    "ingredientes": "18g de extracción de espresso puro, 30g de leche condensada azucarada"
  },
  {
    "nombre": "Latte Vainilla",
    "descripcion": "Interpretación aromática de la clásica bebida texturizada. Incorpora un perfil floral sutil que se amalgama impecablemente con la microespuma láctea y los matices del tueste del café, logrando una taza de dulzor elegante. Dato curioso: La vainilla auténtica es la segunda especia más cara del mundo después del azafrán, debido a que sus flores deben ser polinizadas meticulosamente a mano.",
    "ingredientes": "18g de extracción de espresso, 150ml de leche texturizada, 15ml de sirope de vainilla premium"
  },
  {
    "nombre": "Frapuccino",
    "descripcion": "Refrescante emulsión fría lograda mediante el licuado a alta velocidad. Su textura es densa, granizada y completamente homogénea, diseñada para mantener su estructura a bajas temperaturas mientras ofrece una experiencia vigorizante. Dato curioso: La idea de licuar café con hielo nació en Grecia en 1957 de pura casualidad, cuando un representante comercial no encontró agua caliente para su bebida.",
    "ingredientes": "30ml de base concentrada de espresso, 120ml de leche entera, 150g de hielo filtrado, 20g de polvo base neutra para frappé, 30g de crema batida"
  },
  {
    "nombre": "Ice Latte",
    "descripcion": "Versión gélida de la receta tradicional, diseñada para resaltar la claridad de los sabores. Se construye vertiendo una extracción pura sobre leche fría y hielo de cristalización lenta, evitando su dilución rápida. Dato curioso: Verter el espresso caliente sobre la leche fría y el hielo, en lugar de hacerlo a la inversa, ayuda a preservar la integridad y acidez del café sin quemarlo.",
    "ingredientes": "18g de extracción de espresso, 150ml de leche entera muy fría (4°C), 120g de hielo filtrado en cubos"
  },
  {
    "nombre": "Hamburguesa clásica",
    "descripcion": "Ensamblaje tradicional que destaca por la frescura de sus componentes. Un jugoso medallón proteico reposa sobre vegetales crujientes, envuelto en pan artesanal. La cocción en plancha sella los jugos y funde el queso a la perfección. Dato curioso: La adición del queso fundido a las hamburguesas se popularizó en la década de 1920 como una técnica para añadir humedad adicional a la carne.",
    "ingredientes": "1 pan brioche (80g), 150g de medallón de carne o pollo (plancha a 200°C), 1 rebanada de queso amarillo (20g), 2 tiras de tocineta ahumada (30g), 20g de lechuga fresca, 30g de tomate rebanado, 150g de papas fritas"
  },
  {
    "nombre": "Hamburguesa de pollo crispy",
    "descripcion": "Contraste magistral de texturas protagonizado por una jugosa pechuga recubierta de un empanizado crujiente y dorado. La técnica de fritura profunda garantiza un interior tierno que resiste la humedad de los vegetales frescos. Dato curioso: El secreto culinario del empanizado extranormalmente crujiente se llama 'doble dragado', alternando la pieza en harina y huevo dos veces antes de freír.",
    "ingredientes": "1 pan brioche (80g), 150g de pechuga empanizada (fritura profunda a 175°C por 8 mins), 1 rebanada de queso (20g), 30g de tocineta, lechuga y tomate frescos, 150g de papas fritas"
  },
  {
    "nombre": "Pasticho con bebida",
    "descripcion": "Obra maestra de la cocina ítalo-venezolana, estructurada en láminas de pasta intercaladas con ragú y salsa bechamel sedosa. El gratinado superior logra una costra dorada que protege la jugosidad melosa del interior. Dato curioso: La palabra 'pasticho' deriva del italiano 'pasticcio', que en la antigüedad hacía referencia a cualquier tipo de pastel relleno con ingredientes muy variados.",
    "ingredientes": "Porción de 300g (láminas de pasta de trigo, 100g de ragú/salsa boloñesa, 80g de salsa bechamel, 50g de quesos mixtos gratinados a 200°C), 2 rebanadas de pan tostado (40g), 350ml de bebida a elección"
  },
  {
    "nombre": "Suprema de pollo",
    "descripcion": "Corte magro de ave cocido a la plancha hasta alcanzar un sellado perfecto. Destaca por su sabor sutil acompañado de una mezcla fresca de hojas verdes, aderezo untuoso y crujientes bastones de papa dorados. Dato curioso: La famosa ensalada César que lo acompaña no nació en Europa, sino en Tijuana, México, en 1924, improvisada por un chef italiano con ingredientes sobrantes.",
    "ingredientes": "200g de milanesa de pollo (sellada en plancha a 180°C), 150g de ensalada César (lechuga, 15g de crutones, 10g de parmesano, 30ml de aderezo clásico), 150g de papas fritas"
  },
  {
    "nombre": "Pollo crispy",
    "descripcion": "Generosa porción de proteína aviar tratada con rebozado especial y sometida a fritura controlada para lograr el máximo nivel de crujencia. Su interior mantiene una humedad extraordinaria que contrasta con la firmeza de su costra. Dato curioso: El sonido crujiente al morder un alimento frito amplifica neurológicamente la percepción de frescura y sabor en nuestro cerebro.",
    "ingredientes": "300g de milanesa doble de pollo con empanizado crispy (fritura a 175°C), 300g de papas fritas corte tradicional (Doble ración)"
  },
  {
    "nombre": "Tequeños",
    "descripcion": "Emblema de la gastronomía local que envuelve bastones de queso en una fina masa de trigo. Su rápida fritura crea una superficie crujiente mientras el interior alcanza un punto de fusión chicloso altamente adictivo. Dato curioso: Su origen se remonta a la ciudad de Los Teques en la década de 1920, elaborados originalmente por cocineras utilizando los restos de masa de la repostería.",
    "ingredientes": "Ración de 10 unidades (25g c/u: 15g de masa de harina de trigo, 10g de queso blanco semiduro), Fritura profunda a 180°C por 3 minutos"
  },
  {
    "nombre": "Pastel hojaldrado",
    "descripcion": "Pieza horneada caracterizada por sus múltiples capas alveoladas y mantecosas. Al hornearse, adquiere un volumen ligero y un color brillante, desprendiendo aromas cálidos que invitan a descubrir su interior. Dato curioso: La técnica de la masa de hojaldre genuina ('laminado') logra separar el pan en cientos de finísimas hojas individuales atrapando vapor de agua durante el horneado.",
    "ingredientes": "120g de masa de hojaldre laminada rica en materia grasa, 50g de relleno tradicional salado, Horneado a 200°C por 20 minutos"
  },
  {
    "nombre": "Cachito",
    "descripcion": "Clásico imprescindible de forma de media luna. Elaborado con masa suave que envuelve su interior ahumado. Su horneado lento le otorga una corteza fina, barnizada y reconfortantemente cálida. Dato curioso: Es el resultado directo de la influencia europea, adaptado a principios del siglo XX por panaderos portugueses en Venezuela buscando una alternativa criolla al cruasán francés.",
    "ingredientes": "120g de masa de panadería enriquecida (ligeramente dulce), 50g de relleno de jamón ahumado picado, Horneado a 180°C por 15 minutos"
  },
  {
    "nombre": "Sándwich clásico",
    "descripcion": "Construcción minimalista y funcional. Rebanadas de pan tostadas encierran lácteos y fiambres, unificados mediante el calor de la plancha que dora el exterior y funde el núcleo de forma uniforme. Dato curioso: Recibe su nombre por el IV Conde de Sandwich en el siglo XVIII, quien pedía su carne entre panes para poder comer sin ensuciarse mientras jugaba a las cartas.",
    "ingredientes": "2 rebanadas de pan de molde (60g), 10g de mantequilla, 40g de jamón cocido en lonchas, 40g de queso amarillo rebanado, Tostado en plancha"
  },
  {
    "nombre": "Malteada",
    "descripcion": "Bebida untuosa que emulsiona lácteos puros con helado. Su batido incorpora aire, resultando en una textura sumamente cremosa, densa y de caída lenta, ideal como un postre bebible. Dato curioso: Las primeras malteadas ('milkshakes') del siglo XIX no eran para niños, sino tónicos revitalizantes para adultos que incluían whisky además de leche.",
    "ingredientes": "200ml de leche entera fría, 150g (aprox. 2 bolas) de helado cremoso, 30ml de sirope de sabor, Procesado mecánico a alta velocidad"
  },
  {
    "nombre": "Merengada",
    "descripcion": "Preparación tradicional de emulsión frutal y láctea. Ofrece cuerpo medio, textura suave y una acidez equilibrada gracias a la grasa láctea que redondea y enaltece el frescor de la fruta. Dato curioso: Licuar frutas directamente con lácteos fríos ralentiza enormemente la oxidación enzimática de la fruta, manteniendo sus colores brillantes intactos por más tiempo.",
    "ingredientes": "150ml de leche entera, 100g de pulpa de fruta natural pura, 100g de hielo triturado, 15g de edulcorante o jarabe simple"
  },
  {
    "nombre": "Batido",
    "descripcion": "Extracción líquida pura procesada exclusivamente con agua. Logra un cuerpo muy ligero, translúcido y altamente hidratante, siendo la opción ideal para acompañar comidas de manera delicada. Dato curioso: Al prescindir de la grasa láctea, el cuerpo humano absorbe el 100% de las vitaminas y nutrientes de la fruta en los primeros 15 minutos de digestión.",
    "ingredientes": "150g de pulpa de fruta natural fresca, 150ml de agua purificada, 100g de hielo filtrado, 15g de edulcorante o jarabe simple"
  },
  {
    "nombre": "Refresco (botella)",
    "descripcion": "Bebida carbonatada comercial. Se caracteriza por su efervescencia estimulante que limpia el paladar, siendo el acompañante perfecto para equilibrar comidas saladas o platos de sabores intensos. Dato curioso: El burbujeo refrescante no es más que dióxido de carbono presurizado en el líquido, un método revolucionario patentado a finales del siglo XVIII.",
    "ingredientes": "350ml (Formato botella): Agua carbonatada, Azúcares o edulcorantes, Saborizantes comerciales"
  },
  {
    "nombre": "Refresco (lata)",
    "descripcion": "Bebida carbonatada comercial. Se caracteriza por su efervescencia estimulante que limpia el paladar, siendo el acompañante perfecto para equilibrar comidas saladas o platos de sabores intensos. Dato curioso: El formato en lata de aluminio se enfría de 3 a 4 veces más rápido en el refrigerador que los envases tradicionales de vidrio o plástico.",
    "ingredientes": "355ml (Formato lata): Agua carbonatada, Azúcares o edulcorantes, Saborizantes comerciales"
  },
  {
    "nombre": "Refresco 1 litro",
    "descripcion": "Bebida carbonatada comercial para compartir. Efervescencia estimulante que limpia el paladar, perfecta para equilibrar comidas saladas o de sabores intensos en la mesa. Dato curioso: Mantener la botella fuertemente cerrada y bien fría conserva mejor el gas, ya que el CO2 se escapa mucho más rápido a temperatura ambiente.",
    "ingredientes": "1000ml (Formato familiar): Agua carbonatada, Azúcares, Saborizantes comerciales"
  },
  {
    "nombre": "Refresco 2 litros",
    "descripcion": "Bebida carbonatada comercial de gran formato. Efervescencia estimulante que limpia el paladar de todo el grupo, equilibrando a la perfección las comidas abundantes. Dato curioso: Las botellas de plástico PET modernas están diseñadas para soportar presiones internas de hasta 90 psi (libras por pulgada cuadrada) provocadas por el gas.",
    "ingredientes": "2000ml (Formato extra familiar): Agua carbonatada, Azúcares, Saborizantes comerciales"
  },
  {
    "nombre": "Agua mineral",
    "descripcion": "Hidratación pura y natural. Libre de calorías, ofrece un perfil de sabor completamente limpio que no interfiere con la degustación de la gastronomía o la pastelería. Dato curioso: El agua mineral auténtica obtiene su peso y 'sensación en boca' gracias a pequeñas trazas de calcio y magnesio adquiridas filtrándose durante años entre las rocas.",
    "ingredientes": "350ml de agua natural embotellada, Trazas de minerales naturales"
  },
  {
    "nombre": "Agua gasificada",
    "descripcion": "Bebida cristalina enriquecida con burbujas presurizadas. Aporta textura estimulante y ligera acidez. Actúa como el mejor limpiador gustativo entre bocados sin añadir azúcar. Dato curioso: En la alta coctelería y el barismo premium, el agua con gas se utiliza para expandir y 'abrir' los aromas de las bebidas de autor al romper sobre la lengua.",
    "ingredientes": "350ml de agua natural embotellada, Infusión de Dióxido de Carbono (CO2) presurizado"
  },
  {
    "nombre": "Soda con limón",
    "descripcion": "Preparación efervescente de gran poder refrescante. Combina agua carbonatada con la acidez del zumo recién exprimido, ideal para hidratar profundamente o cortar comidas grasas. Dato curioso: La combinación del ácido cítrico con las burbujas estimula directamente el nervio trigémino en la boca, engañando al cerebro con una falsa sensación de frío glaciar.",
    "ingredientes": "200ml de agua gasificada (soda), 30ml de zumo de limón fresco, 120g de hielo en cubos"
  },
  {
    "nombre": "Gatorade",
    "descripcion": "Bebida isotónica formulada para una rehidratación rápida. Perfil salino-dulce de textura fluida, diseñada para reponer electrolitos de manera eficiente. Dato curioso: Esta fórmula nació en 1965 en un laboratorio de la Universidad de Florida para ayudar exclusivamente a su equipo de fútbol americano, los 'Gators', a sobrevivir el implacable calor del verano.",
    "ingredientes": "500ml de bebida deportiva: Agua, 30g de carbohidratos/azúcares, Electrolitos (sodio y potasio), Saborizantes"
  },
  {
    "nombre": "Yuki Pack",
    "descripcion": "Bebida comercial frutal de textura ligera presentada en un formato práctico. Representa una opción accesible y agradable, perfecta para acompañar bollería en cualquier merienda. Dato curioso: Para garantizar su larga vida útil sin conservantes químicos pesados, estos jugos son sometidos a temperaturas ultra-altas durante apenas un par de segundos (pasteurización flash).",
    "ingredientes": "200ml de bebida en envase tetra pack: Agua, Concentrado de fruta (10-20%), Azúcares, Saborizantes"
  },
  {
    "nombre": "Gingerbeer",
    "descripcion": "Bebida carbonatada premium de carácter especiado. Destaca por su efervescencia firme y un perfil dulce que evoluciona hacia un sutil picor natural en la garganta. Dato curioso: A pesar de llamarse 'cerveza', la versión moderna no contiene alcohol; su característico 'mordisco' o picor se debe al gingerol, el potente compuesto bioactivo de la raíz de jengibre.",
    "ingredientes": "300ml de bebida carbonatada: Agua, Azúcar de caña, Extracto natural concentrado de jengibre"
  },
  {
    "nombre": "Nestea grande",
    "descripcion": "Infusión fría que combina extracto de té con notas frutales. Proporciona hidratación profunda con un equilibrio perfecto entre la ligera astringencia herbal y su dulzor pronunciado. Dato curioso: El té con hielo, que hoy parece tan común, fue inventado e introducido al mundo en la Feria Mundial de San Luis de 1904 durante una ola de calor asfixiante.",
    "ingredientes": "400ml de agua filtrada, 25g de polvo base (extracto de té y azúcar), 150g de hielo cristalino"
  },
  {
    "nombre": "Toddy frío",
    "descripcion": "Versión refrescante de la clásica bebida achocolatada y malteada. Disuelta finamente en base láctea fría, logra una textura fluida que evoca nostalgia por su dulce sabor a cacao. Dato curioso: Aunque en Latinoamérica es famoso por su consumo en frío en las playas, en la década de 1930 se comercializaba en Estados Unidos como una bebida exclusiva para entrar en calor.",
    "ingredientes": "200ml de leche entera fría, 40g de polvo achocolatado vitaminado (Toddy), 100g de hielo, Mezclado vigoroso"
  },
  {
    "nombre": "Chocolate caliente",
    "descripcion": "Infusión espesa de puro cacao y lácteos. Su preparación térmica resulta en una textura aterciopelada y un cuerpo denso que cubre suavemente el paladar brindando una sensación hogareña. Dato curioso: Para las antiguas civilizaciones Maya y Azteca, el cacao líquido era considerado 'la bebida de los dioses' y sus granos tenían tanto valor que se usaban como moneda oficial.",
    "ingredientes": "200ml de leche entera, 30g de cacao puro en polvo premium, 15g de azúcar, Emulsionado a 70°C"
  },
  {
    "nombre": "Panettone navideño",
    "descripcion": "Clásico bollo festivo de gran volumen y estructura alveolada, fruto de una meticulosa fermentación, bañado con cobertura de chocolate oscuro. Ideal para mesas de celebración. Dato curioso: Según la leyenda italiana, este postre fue inventado en el siglo XV por un aprendiz de cocina llamado Toni ('Pan de Toni') para salvar un banquete de Navidad arruinado.",
    "ingredientes": "500g de masa de harina de fuerza (72 horas de fermentación), 150g de mantequilla, 100g de cobertura de chocolate oscuro, 30g de hilos de chocolate blanco decorativos"
  },
  {
    "nombre": "Torta tres leches",
    "descripcion": "Bizcocho esponjoso sometido a una inmersión prolongada en tres lácteos. Su fluida textura se funde instantáneamente, balanceada con una nube de ligero merengue suizo. Dato curioso: La fama mundial de este postre explotó en los años 40, cuando las compañías productoras de leche condensada comenzaron a imprimir la receta en la parte posterior de todas sus latas.",
    "ingredientes": "150g de bizcocho esponja de vainilla, 100ml de leche entera, 100ml de leche evaporada, 100ml de leche condensada, 50g de merengue suizo tostado"
  },
  {
    "nombre": "Torta Rica Tentación",
    "descripcion": "Especialidad estructurada en capas perfectas, intercalada con rellenos untuosos y protegida por una cobertura sedosa. Ofrece un juego complejo de densidades en un postre de autor. Dato curioso: Históricamente, las tortas construidas con múltiples capas eran el máximo símbolo de riqueza de una familia, dada la complejidad técnica y los costosos ingredientes requeridos para sostenerlas.",
    "ingredientes": "200g de bizcocho especial de la casa (ensamblaje de 3 capas), 100g de relleno untuoso artesanal, 50g de cobertura premium fundida"
  },
  {
    "nombre": "Torta de chocolate",
    "descripcion": "Bizcocho denso elaborado con cacao de alta pureza. Presenta una miga firme y húmeda, estructurada por gruesas capas de ganache. Una experiencia intensa y aterciopelada. Dato curioso: La torta de chocolate esponjosa solo fue posible a mediados del siglo XIX, cuando un químico holandés inventó el proceso mecánico para extraer polvo de cacao puro del duro grano.",
    "ingredientes": "150g de bizcocho húmedo (contiene 30g de cacao puro en polvo), 80g de crema ganache de chocolate oscuro (54% cacao) en relleno y cobertura"
  },
  {
    "nombre": "Torta de zanahoria",
    "descripcion": "Bizcocho rústico enriquecido con tubérculos frescos y especias cálidas. Destaca por el contraste excepcional con la suavidad de un firme glaseado de queso crema. Dato curioso: Durante la Edad Media en Europa, el azúcar era un lujo inalcanzable, por lo que los panaderos comenzaron a usar ralladura de zanahoria como el endulzante principal en sus postres dulces.",
    "ingredientes": "150g de bizcocho especiado (contiene 50g de zanahoria fresca rallada, aceite y canela), 60g de frosting clásico de queso crema"
  },
  {
    "nombre": "Brownie con helado",
    "descripcion": "Contraste térmico absoluto. Un recuadro denso de bizcocho cálido sirve como base para una esfera gélida de helado que, al fundirse, baña todo en una salsa láctea. Dato curioso: Este famoso bizcocho sin levadura nació en Chicago en 1893, cuando una dama de sociedad pidió al chef del hotel un pastelillo que fuera lo suficientemente pequeño para caber en una caja de almuerzo.",
    "ingredientes": "120g de brownie artesanal (cacao, harina, mantequilla), 1 esfera de helado de vainilla (60g), 20g de salsa de chocolate caliente fundido"
  },
  {
    "nombre": "Galletas",
    "descripcion": "Piezas horneadas con precisión para un borde crujiente y un núcleo tierno. Su masa rica en mantequilla desprende aromas cálidos, perfectas para armonizar extracciones de café. Dato curioso: La famosa 'galleta con chispas de chocolate' fue inventada accidentalmente en 1930, cuando una cocinera agregó trozos de barra esperando que se derritieran por completo y tiñeran la masa.",
    "ingredientes": "Pieza de 50g: Harina de trigo, 15g de mantequilla, Azúcar rubia, 10g de chispas de chocolate, Horneado a 180°C por 12 minutos"
  },
  {
    "nombre": "Ponquesitos x2",
    "descripcion": "Pareja de magdalenas esponjosas horneadas en capacillos para conservar su humedad. Resultan un bocado ligero, aireado y sumamente reconfortante para acompañar bebidas. Dato curioso: En el siglo XVIII se les llamaba 'pasteles de números', ya que su receta original usaba una proporción simple de 1-2-3-4 ingredientes para que los panaderos no tuvieran que leer la receta.",
    "ingredientes": "2 unidades (60g c/u): Harina de trigo, Huevos, 20g de materia grasa, Azúcar, Leche, Vainilla, Horneados a 170°C por 20 minutos"
  }
]
TEXTOS_MENU;
    $lista = json_decode($json, true);
    return is_array($lista) ? $lista : array();
}
