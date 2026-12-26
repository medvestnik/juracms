<?php
$actions = [
    'fix_duplicates' => ['Видалити дублікати сторінок', 'Залишає першу сторінку з кожним slug, видаляє дублікати без прив\'язаного роуту.'],
    'fix_templates'  => ['Виправити шаблони системних сторінок', 'Приводить template сторінок home/contacts у відповідність до їх slug.'],
    'rebuild_routes' => ['Відновити роути базових сторінок', 'Перестворює роути для home ("/"), about, contacts, blog за їхніми slug.'],
    'rebuild_menu'   => ['Перебудувати головне меню', 'Очищає меню "main" і заповнює його базовими пунктами: Головна, Блог, Контакти.'],
    'refresh_demo_content' => ['Оновити демо-текст сторінок', 'Перезаписує вміст сторінок home/about/contacts актуальним демо-текстом.'],
    'install_demo_data' => ['Встановити демо-дані', 'Додає кілька прикладів публікацій у блог. Безпечно виконувати повторно — вже додані записи не дублюються.'],
    'clear_cache' => ['Очистити кеш сторінок', 'Видаляє всі закешовані HTML-сторінки. Кеш також очищується автоматично при будь-якому збереженні в адмінці.'],
];
?>
<?php if (!empty($flash_success)): ?>
<div class="jura-alert" style="margin-bottom:1rem;white-space:pre-line"><?= e($flash_success) ?></div>
<?php endif; ?>
<?php if (!empty($flash_error)): ?>
<div class="jura-alert" style="margin-bottom:1rem;background:#fff1f2;border-color:#fecdd3;color:#9f1239;white-space:pre-line"><?= e($flash_error) ?></div>
<?php endif; ?>

<?php if (is_dir(BASE_PATH . '/install')): ?>
<section class="jura-card" style="margin-bottom:1rem;border-color:#fecdd3;background:#fff1f2;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
  <div>
    <strong style="color:#9f1239">⚠ Каталог /install/ усе ще доступний</strong>
    <p style="font-size:.85rem;color:#9f1239;margin:.35rem 0 0">Після встановлення CMS цю папку варто видалити — вона дозволяє повторно запустити майстер встановлення.</p>
  </div>
  <form method="post" onsubmit="return confirm('Видалити папку /install/? Цю дію не можна скасувати.');">
    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="delete_install_dir">
    <button class="jura-btn" style="color:#fff;background:#e11d48;border-color:#e11d48" type="submit">Видалити /install/</button>
  </form>
</section>
<?php endif; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:1rem">
  <?php foreach ($actions as $action => [$label, $desc]): ?>
  <section class="jura-card" style="display:flex;flex-direction:column;gap:.6rem">
    <div>
      <strong><?= e($label) ?></strong>
      <p style="font-size:.85rem;color:#64748b;margin:.35rem 0 0"><?= e($desc) ?></p>
    </div>
    <form method="post" style="margin-top:auto">
      <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= e($action) ?>">
      <button class="jura-btn jura-btn-secondary" type="submit">Виконати</button>
    </form>
  </section>
  <?php endforeach; ?>
</div>
