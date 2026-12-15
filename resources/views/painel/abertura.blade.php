{{-- Tela de abertura depois do login. Some sozinha pelo CSS, mesmo se o JavaScript falhar. --}}
@php
    // Mesma validação da logo (D28): só arquivo real dentro de public/; caminho inválido cai na logo.
    $animacao = \App\Support\CompanyLogo::publicRelativePath((string) config('company.loading_path'));
    $logo = \App\Support\CompanyLogo::publicRelativePath();
    $video = $animacao && preg_match('/\.(mp4|webm)$/i', $animacao);
@endphp
<div id="painel-abertura" role="status" aria-label="Carregando" @class(['painel-abertura', 'painel-abertura-video' => $video])>
    @if ($video)
        <video src="{{ asset($animacao) }}" autoplay muted playsinline aria-hidden="true"></video>
    @elseif ($animacao)
        <img src="{{ asset($animacao) }}" alt="">
    @elseif ($logo)
        <img src="{{ asset($logo) }}" alt="" class="painel-abertura-logo">
    @else
        <span class="painel-abertura-nome">{{ config('company.name') ?: config('app.name') }}</span>
    @endif
</div>
<style>
    .painel-abertura {
        position: fixed;
        inset: 0;
        z-index: 1000;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #0a0a0a;
        animation: painel-abertura-sai 0.4s ease 1.6s forwards;
    }

    /* Teto do vídeo: se o "ended" não chegar, some aos 4 s. */
    .painel-abertura-video {
        animation-delay: 4s;
    }

    .painel-abertura img,
    .painel-abertura video {
        max-width: min(60vw, 24rem);
        max-height: 60vh;
    }

    .painel-abertura-logo {
        width: 7rem;
        border-radius: 22%;
    }

    .painel-abertura-nome {
        color: #fafafa;
        font-size: 1.75rem;
        font-weight: 600;
    }

    .painel-abertura-logo,
    .painel-abertura-nome {
        animation: painel-abertura-entra 1.4s ease-out both;
    }

    @keyframes painel-abertura-entra {
        from {
            opacity: 0;
            transform: scale(0.92);
            filter: drop-shadow(0 0 0 rgb(255 255 255 / 0));
        }

        60% {
            opacity: 1;
            transform: scale(1);
            filter: drop-shadow(0 0 28px rgb(255 255 255 / 0.22));
        }

        to {
            opacity: 1;
            transform: scale(1);
            filter: drop-shadow(0 0 10px rgb(255 255 255 / 0.08));
        }
    }

    /* visibility hidden no fim: a tela deixa de receber cliques. */
    @keyframes painel-abertura-sai {
        to {
            opacity: 0;
            visibility: hidden;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .painel-abertura,
        .painel-abertura-video {
            animation: painel-abertura-sai 0.2s ease 0.5s forwards;
        }

        .painel-abertura * {
            animation: none;
        }
    }
</style>
@if ($video)
    <script>
        // O vídeo terminou (ou não carregou): some já, sem esperar o teto do CSS.
        (() => {
            const tela = document.getElementById('painel-abertura');
            const sair = () => tela.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 400, fill: 'forwards' }).onfinish = () => tela.remove();
            tela.querySelector('video').addEventListener('ended', sair, { once: true });
            tela.querySelector('video').addEventListener('error', sair, { once: true });
        })();
    </script>
@endif
