{{-- Páginas de erro (404, 403, 500...) no visual preto fosco (D24), com o nome da oficina e sem "Laravel". --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('company.name') ?: config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #0a0a0a; color: #fafafa; font-family: Inter, system-ui, sans-serif; }
        main { background: #171717; border-radius: 18px; padding: 40px 48px; text-align: center; }
        .marca { font-weight: 600; font-size: 18px; }
        .codigo { color: #a3a3a3; font-size: 15px; margin-top: 24px; }
        h1 { font-size: 24px; font-weight: 600; margin: 6px 0 28px; }
        a { display: inline-block; background: #fafafa; color: #0a0a0a; text-decoration: none; font-weight: 500; font-size: 15px; padding: 11px 16px; border-radius: 12px; }
        a:hover { background: #e5e5e5; }
    </style>
</head>
<body>
    <main>
        <div class="marca">{{ config('company.name') ?: config('app.name') }}</div>
        <div class="codigo">Erro @yield('code')</div>
        <h1>@yield('message')</h1>
        <a href="{{ url('/admin') }}">Voltar ao painel</a>
    </main>
</body>
</html>
