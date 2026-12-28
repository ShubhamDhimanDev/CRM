{{--
    The loading screen before the scripts run. It lets clicks through, and goes
    in three ways: `SplashEnd` ends it, it hides itself after 6 seconds, and
    without scripts it never shows. So it can never lock anyone out.
--}}
<style>
    #splash {
        position: fixed;
        inset: 0;
        z-index: 100;
        display: grid;
        place-content: center;
        justify-items: center;
        gap: 1.25rem;
        background: linear-gradient(160deg, #ebe9fb, #d5e2f8);
        color: #0b0b0c;
        pointer-events: none;
        transition: opacity 280ms ease, visibility 0s 280ms;
        animation: splash-out 300ms 6s ease forwards;
    }

    .dark #splash {
        background: linear-gradient(160deg, #08080a, #0d0d12);
        color: #f5f5f7;
    }

    #splash.is-done {
        opacity: 0;
        visibility: hidden;
    }

    /* A fast page never shows more than the plain background. */
    #splash > * {
        animation: splash-in 400ms 160ms ease backwards;
    }

    #splash img {
        max-width: 14rem;
        height: 3rem;
        object-fit: contain;
    }

    #splash p {
        margin: 0;
        font: 300 2rem/1.1 Outfit, ui-sans-serif, system-ui, sans-serif;
        letter-spacing: -0.02em;
        text-align: center;
    }

    #splash .splash-mark {
        position: relative;
        width: 7rem;
        height: 0.75rem;
        border-radius: 999px;
        overflow: hidden;
        background: #0b0b0c;
    }

    .dark #splash .splash-mark {
        background: #26262a;
    }

    #splash .splash-mark::before {
        content: '';
        position: absolute;
        inset: 0.1875rem;
        width: 2rem;
        border-radius: 999px;
        background: var(--brand-accent, #c5f56b);
        animation: splash-run 1.1s cubic-bezier(0.65, 0, 0.35, 1) infinite alternate;
    }

    @keyframes splash-run {
        to {
            transform: translateX(4.625rem);
        }
    }

    @keyframes splash-in {
        from {
            opacity: 0;
        }
    }

    @keyframes splash-out {
        to {
            opacity: 0;
            visibility: hidden;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #splash .splash-mark::before {
            animation: none;
            width: calc(100% - 0.375rem);
        }
    }
</style>
<noscript>
    <style>
        #splash {
            display: none;
        }
    </style>
</noscript>
