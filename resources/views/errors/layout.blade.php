{{--
    Pages d'erreur autonomes : aucune dépendance au build Vite, à la session ou
    à la base, pour rester affichables même quand l'application est en panne.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - NÉRÉ Mining</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <style>
        :root { color-scheme: light; --fond: #f7f8f9; --carte: #ffffff; --texte: #1b2126; --doux: #515c66; --rouge: #c83530; }
        @media (prefers-color-scheme: dark) { :root { color-scheme: dark; --fond: #0f1418; --carte: #161c21; --texte: #eef1f3; --doux: #a7b1b9; --rouge: #e06c67; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--fond); color: var(--texte); font-family: 'Segoe UI', system-ui, -apple-system, Arial, sans-serif; }
        main { width: 100%; max-width: 32rem; padding: 2rem 1.5rem; border-radius: 1.25rem; background: var(--carte); text-align: center; box-shadow: 0 20px 40px -24px rgb(0 0 0 / 35%); }
        img { display: block; width: 100%; max-width: 20rem; height: auto; margin: 0 auto 1.25rem; }
        .code { margin: 0; font-size: .8rem; font-weight: 700; letter-spacing: .12em; color: var(--rouge); }
        h1 { margin: .35rem 0 .5rem; font-size: 1.5rem; }
        p { margin: 0; line-height: 1.6; color: var(--doux); }
        a { display: inline-block; margin-top: 1.5rem; padding: .7rem 1.3rem; border-radius: 999px; background: var(--rouge); color: #fff; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <main>
        <img src="{{ asset('images/illustrations/'.$__env->yieldContent('illustration').'.svg') }}" alt="" aria-hidden="true">
        <p class="code">ERREUR @yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/') }}">Retour à l’accueil</a>
    </main>
</body>
</html>
