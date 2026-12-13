@extends('layouts.app')
@section('title', 'Asistente Yaku')

@section('content')
<header class="page-head">
    <div>
        <h1>Yaku, tu asistente agrícola</h1>
        <p>Pregúntale por el riego de tus parcelas, heladas, cultivos o cómo conectar tu ESP32. Yaku conoce tus parcelas, el clima y tus sensores.</p>
    </div>
    <div class="head-actions">
        <span class="tag lvl lvl-{{ $conIa ? 'ok' : 'alto' }}">{{ $conIa ? 'IA conectada (Gemini)' : 'Modo básico sin IA' }}</span>
        <button type="button" class="btn" data-yaku-limpiar><x-icono name="borrar" :size="18" />Nueva conversación</button>
    </div>
</header>

<section class="panel yaku-page" data-yaku data-yaku-modo="pagina">
    <div class="yaku-log" data-yaku-log aria-live="polite"></div>
    <div class="yaku-sug" data-yaku-sug>
        <button type="button" class="chip">¿Qué parcela debo regar hoy?</button>
        <button type="button" class="chip">¿Hay riesgo de helada esta semana?</button>
        <button type="button" class="chip">¿Cómo conecto mi ESP32?</button>
        <button type="button" class="chip">¿Cuánta agua necesita mi cultivo?</button>
        <button type="button" class="chip">¿Cuándo es mejor fumigar?</button>
    </div>
    <form class="yaku-form" data-yaku-form>
        <label for="yaku-in" class="sr-only">Escribe tu pregunta</label>
        <textarea id="yaku-in" class="textarea" rows="1" maxlength="800" placeholder="Escribe tu pregunta para Yaku..." required></textarea>
        <button type="submit" class="btn btn-primary" aria-label="Enviar"><x-icono name="derecha" :size="20" /></button>
    </form>
</section>
@endsection
