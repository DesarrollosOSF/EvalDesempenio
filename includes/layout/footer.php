        </main>

        <footer class="app-footer">
            <span>© <?= date('Y') ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></span>
            <span class="d-none d-sm-inline">Sistema de evaluación de desempeño</span>
        </footer>
    </div>
</div>

<script src="<?= asset('vendor/bootstrap.bundle.min.js') ?>"></script>
<?php if (!empty($useChart)): ?>
<script src="<?= asset('vendor/chart.umd.min.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset('js/app.js') ?>"></script>
<?php if (!empty($inlineScript)): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>
