@php
    $indice = [
        ['comanda', 'Una buena comanda dice todo una sola vez'],
        ['cola', 'Una sola cola, en orden de llegada'],
        ['estados', 'Que se sepa en qué va cada pedido'],
        ['tiempos', 'Mida cuánto espera cada mesa'],
        ['rondas', 'Las rondas: el postre no es un pedido nuevo'],
        ['pico', 'La hora pico se prepara antes'],
    ];
@endphp
@extends('blog.articulo')

@section('cuerpo')
    <p>Casi todos los problemas de la cocina en hora pico empiezan antes de la cocina: en cómo se anota el pedido y en cómo llega. Un plato que sale tarde o equivocado rara vez es culpa de una sola persona; es un sistema de comandas que depende de la memoria y de la letra. Estas son las prácticas que ordenan el camino del salón a la cocina, con papel o con pantalla.</p>

    <h2 id="comanda">Una buena comanda dice todo una sola vez</h2>
    <p>La comanda es una instrucción, no un recordatorio. Debe poder entenderla alguien que no estuvo en la mesa:</p>
    <ul>
        <li><strong>Mesa y hora</strong> en la parte de arriba, siempre en el mismo lugar.</li>
        <li><strong>Un plato por línea</strong>, con su cantidad.</li>
        <li><strong>Las notas junto al plato al que pertenecen</strong>: «sin cebolla», «término tres cuartos», «alergia al maní». Una nota suelta al final de la comanda es una nota que alguien va a aplicar al plato equivocado.</li>
        <li><strong>Nombres de platos iguales a los del menú</strong>. Si el mesero escribe abreviaturas propias, la cocina tiene que adivinar.</li>
    </ul>
    <p>Las alergias merecen un trato aparte: acuerde con su equipo una forma de marcarlas que nadie pueda pasar por alto.</p>

    <h2 id="cola">Una sola cola, en orden de llegada</h2>
    <p>El clavo de las comandas existe por una razón: dar un orden. El problema es que el orden se rompe cuando alguien saca una comanda «para ver» y la vuelve a colgar en otro lugar. Sea en papel o en pantalla, la regla es la misma: <strong>los pedidos se atienden en el orden en que llegaron</strong>, y cualquier excepción (una mesa con niños, un pedido para llevar urgente) se decide en voz alta y no a escondidas.</p>
    <p>Si su cocina tiene partes separadas, como la plancha, las frituras y las bebidas, cada parte necesita saber qué le toca. Con papel, eso suele resolverse con copias de la comanda; con un sistema, depende de cómo organice la pantalla de cocina.</p>

    <h2 id="estados">Que se sepa en qué va cada pedido</h2>
    <p>La pregunta que más interrumpe a una cocina es «¿cómo va la mesa cinco?». Se evita si cada pedido tiene un estado visible para todos:</p>
    <ol>
        <li><strong>Nuevo:</strong> llegó y nadie lo ha empezado.</li>
        <li><strong>En preparación:</strong> alguien lo tomó.</li>
        <li><strong>Listo:</strong> está en el pase esperando al mesero.</li>
    </ol>
    <p>Con papel, se puede hacer moviendo la comanda de un clavo a otro. Con una pantalla de cocina, se marca con un toque y el mesero lo ve en su celular sin tener que entrar a preguntar.</p>

    <h2 id="tiempos">Mida cuánto espera cada mesa</h2>
    <p>Lo que no se mide se discute. Anote la hora en que llega cada comanda y acuerde con su equipo dos límites: a partir de cuántos minutos un pedido «se está atrasando» y a partir de cuántos es urgente. Esos números dependen de su menú (un casado no tarda lo mismo que un pescado entero), pero tenerlos convierte la sensación de «hoy estamos lentos» en algo que se puede revisar.</p>
    <p>En la <a href="{{ route('soluciones.comandas') }}">pantalla de cocina de {{ \App\Support\Comercial::marca() }}</a>, por ejemplo, los minutos de espera de cada comanda cambian de color a los 10 y a los 20 minutos para que la cocina vea de un vistazo qué atender primero.</p>

    <h2 id="rondas">Las rondas: el postre no es un pedido nuevo</h2>
    <p>Una mesa pide la comida, después las bebidas y al final el postre. Si cada vez se abre una comanda nueva sin relación con la anterior, la cocina pierde el contexto y la caja termina con tres cuentas para una sola mesa. Trate cada pedido adicional como una <strong>ronda</strong> del mismo pedido: misma mesa, misma cuenta, con la indicación de qué ronda es.</p>

    <h2 id="pico">La hora pico se prepara antes</h2>
    <ul>
        <li><strong>Mise en place completa</strong> antes de abrir: lo picado, lo porcionado y lo precocido listo para el volumen esperado.</li>
        <li><strong>Menú corto en los días más fuertes</strong>: si un plato frena la cocina, considere sacarlo de la oferta en esos días.</li>
        <li><strong>Un responsable del pase</strong>: una persona que revisa que lo que sale coincide con la comanda antes de entregarlo.</li>
        <li><strong>Revisión al cierre</strong>: cinco minutos para hablar de qué se atrasó y por qué, mientras está fresco.</li>
    </ul>

    <h3>Del papel a la pantalla</h3>
    <p>Todo lo anterior se puede hacer con papel y disciplina. Una pantalla de cocina no reemplaza la disciplina, pero quita los pasos donde más se pierde: el mesero ya no camina hasta la cocina, la letra deja de importar, las notas quedan pegadas a su plato y el aviso de «listo» llega solo. Si está pensando en dar ese paso, le puede servir <a href="{{ route('blog.articulo', 'como-elegir-software-para-restaurante') }}">cómo elegir un software para su restaurante</a>.</p>
@endsection
