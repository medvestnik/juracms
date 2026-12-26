<?php
$rows = $submissions ?? [];
$perPage = (int) ($per_page ?? 30);
$pageUrl = static fn(int $p): string => '/admin/form-submissions?' . http_build_query(['page'=>$p,'per_page'=>$perPage]);
?>
<section class="jura-card">
  <h2 style="margin-top:0">Заявки з сайту <small style="font-weight:400;color:#64748b">(<?= (int)$total ?>)</small></h2>
  <p style="color:#64748b">Усі заявки, отримані через стандартні форми JuraCMS. Сповіщення поштою та Telegram налаштовуються в розділі <a href="/admin/settings">Налаштування</a>.</p>
  <?php if (!empty($flash_success)): ?><div class="jura-alert"><?= e($flash_success) ?></div><?php endif; ?>
  <?php if (!empty($flash_error)): ?><div class="jura-alert" style="color:#9f1239"><?= e($flash_error) ?></div><?php endif; ?>
  <form method="get" action="/admin/form-submissions" style="display:flex;gap:.5rem;align-items:center;margin-bottom:1rem">
    <label for="submissions-per-page">На сторінці:</label>
    <select class="jura-input" id="submissions-per-page" name="per_page" style="width:auto;margin:0" onchange="this.form.submit()">
      <?php foreach ([10,30,50,100] as $n): ?><option value="<?= $n ?>" <?= $n === $perPage ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="jura-btn" type="submit">Застосувати</button></noscript>
  </form>
  <form id="submissions-bulk" method="post" action="/admin/form-submissions/delete" onsubmit="return confirmSubmissionDelete()">
    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="page" value="<?= (int)$page ?>">
    <input type="hidden" name="per_page" value="<?= $perPage ?>">
  </form>
  <div style="overflow-x:auto">
    <table style="width:100%;border-collapse:collapse">
      <thead><tr><th style="width:32px"><input type="checkbox" aria-label="Вибрати всі заявки на сторінці" onclick="document.querySelectorAll('.submission-cb').forEach(c=>c.checked=this.checked)"></th><th style="text-align:left;padding:12px">Дата</th><th style="text-align:left;padding:12px">Форма</th><th style="text-align:left;padding:12px">Контакт</th><th style="text-align:left;padding:12px">Тема та повідомлення</th><th style="text-align:right;padding:12px">Видалити</th></tr></thead>
      <tbody>
      <?php foreach($rows as $item): $payload=json_decode((string)($item['payload_json']??'{}'),true);$payload=is_array($payload)?$payload:[]; ?>
        <tr style="border-top:1px solid #e2e8f0">
          <td style="padding:12px"><input class="submission-cb" form="submissions-bulk" type="checkbox" name="ids[]" value="<?= (int)$item['id'] ?>" aria-label="Вибрати заявку <?= (int)$item['id'] ?>"></td>
          <td style="padding:12px;white-space:nowrap"><?= e((string)($item['created_at']??'')) ?></td>
          <td style="padding:12px"><?= e((string)($item['form_code']??'')) ?></td>
          <td style="padding:12px"><strong><?= e((string)($item['name']??'')) ?></strong><div><?= e((string)($item['phone']??'')) ?></div><div><?= e((string)($item['email']??'')) ?></div></td>
          <td style="padding:12px;max-width:540px">
            <?php if(!empty($payload['topic'])): ?><strong><?= e((string)$payload['topic']) ?></strong><?php endif; ?>
            <div style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e((string)($item['message']??'')) ?></div>
            <?php if(!empty($item['source_url'])): ?><small style="color:#64748b"><?= e((string)$item['source_url']) ?></small><?php endif; ?>
          </td>
          <td style="padding:12px;text-align:right;white-space:nowrap">
            <form method="post" action="/admin/form-submissions/delete" style="margin:0" onsubmit="return confirm('Видалити цю заявку?')">
              <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="page" value="<?= (int)$page ?>">
              <input type="hidden" name="per_page" value="<?= $perPage ?>">
              <input type="hidden" name="ids[]" value="<?= (int)$item['id'] ?>">
              <button class="jura-btn" type="submit" style="background:#fff1f2;color:#9f1239;border:1px solid #fecdd3">Видалити</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if(!$rows): ?><tr><td colspan="6" style="padding:20px;color:#64748b">Заявок ще немає.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($rows): ?>
    <button class="jura-btn" form="submissions-bulk" type="submit" style="margin-top:1rem;background:#fff1f2;color:#9f1239;border:1px solid #fecdd3">Видалити вибрані</button>
  <?php endif; ?>
  <script>
    function confirmSubmissionDelete() {
      var n = document.querySelectorAll('.submission-cb:checked').length;
      if (!n) { alert('Виберіть хоча б одну заявку.'); return false; }
      return confirm('Видалити вибрані заявки (' + n + ')?');
    }
  </script>
  <?php if ($pages > 1): ?>
  <nav aria-label="Сторінки заявок" style="display:flex;justify-content:center;align-items:center;gap:.4rem;margin-top:1.2rem;flex-wrap:wrap">
    <?php if ($page > 1): ?><a class="jura-btn jura-btn-secondary" href="<?= e($pageUrl($page-1)) ?>">← Попередні</a><?php endif; ?>
    <?php $start=max(1,$page-2); $end=min($pages,$page+2); ?>
    <?php if ($start>1): ?><a class="jura-btn jura-btn-secondary" href="<?= e($pageUrl(1)) ?>">1</a><?php if ($start>2): ?>…<?php endif; ?><?php endif; ?>
    <?php for ($pg=$start;$pg<=$end;$pg++): ?>
      <a class="jura-btn <?= $pg===$page?'jura-btn-primary':'jura-btn-secondary' ?>" <?= $pg===$page?'aria-current="page"':'' ?> href="<?= e($pageUrl($pg)) ?>"><?= $pg ?></a>
    <?php endfor; ?>
    <?php if ($end<$pages): ?><?php if ($end<$pages-1): ?>…<?php endif; ?><a class="jura-btn jura-btn-secondary" href="<?= e($pageUrl($pages)) ?>"><?= (int)$pages ?></a><?php endif; ?>
    <?php if ($page<$pages): ?><a class="jura-btn jura-btn-secondary" href="<?= e($pageUrl($page+1)) ?>">Наступні →</a><?php endif; ?>
  </nav>
  <?php endif; ?>
</section>
