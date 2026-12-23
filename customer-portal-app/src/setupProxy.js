module.exports = function(app) {
    const connectSources = [
        "'self'",
        'http://localhost:3000',
        'http://econobis.test:8000',
        'https://*.econobis.nl',
        'https://econobis-xaris.nl',
        'https://api.privatecaptcha.com',
    ];

    const contentSecurityPolicy =
        [
            "default-src 'self'",
            "script-src 'self' 'wasm-unsafe-eval' https://cdn.privatecaptcha.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob: https:",
            `connect-src ${connectSources.join(' ')}`,
            "worker-src 'self' blob:",
            "child-src 'self' blob:",
            "frame-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
        ].join('; ') + ';';

    app.use((req, res, next) => {
        res.setHeader('Content-Security-Policy', contentSecurityPolicy);
        next();
    });
};
