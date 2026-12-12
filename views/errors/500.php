<div class="min-h-screen flex items-center justify-center px-4">
    <div class="text-center max-w-md">
        <div class="text-8xl font-black text-red-500 mb-4" style="line-height:1">500</div>
        <h1 class="text-2xl font-bold text-slate-800 mb-3">Something went wrong</h1>
        <p class="text-slate-500 mb-2">We hit an unexpected error. Our team has been notified.</p>
        <p class="text-slate-400 text-sm mb-8">If this keeps happening, please contact support.</p>
        <div class="flex flex-col sm:flex-row gap-3 justify-center">
            <a href="javascript:location.reload()"
                class="px-6 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl transition-all">
                Try Again
            </a>
            <a href="<?= current_user() ? '/' : '/login' ?>"
                class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl transition-all">
                Go to Dashboard
            </a>
        </div>
        <div class="mt-8 p-4 bg-slate-50 rounded-xl border border-slate-200">
            <p class="text-xs text-slate-400">Need help?
                <a href="mailto:<?= e(setting('support_email') ?: 'bestdataofferzone@gmail.com') ?>" class="text-blue-500 hover:underline"><?= e(setting('support_email') ?: 'bestdataofferzone@gmail.com') ?></a>
            </p>
        </div>
    </div>
</div>

