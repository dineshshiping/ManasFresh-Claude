<?php
/** @var string $site */
/** @var array $c */
/** @var ?string $toName */
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= e($c['subject']) ?></title></head>
<body style="margin:0;padding:0;background:#f4f7f2;font-family:Arial,Helvetica,sans-serif;color:#1f2d1f">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f7f2;padding:24px 0">
  <tr><td align="center">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden">
      <tr><td style="background:#2f7d32;color:#ffffff;padding:16px 24px;font-size:20px;font-weight:bold"><?= e($site) ?></td></tr>
      <tr><td style="padding:24px;font-size:15px;line-height:1.5">
        <p>Hello<?= $toName ? ' ' . e($toName) : '' ?>,</p>
        <?php foreach ($c['lines'] as $line): ?>
          <p><?= $line /* already escaped by the template */ ?></p>
        <?php endforeach; ?>
        <?php if (!empty($c['action'])): ?>
          <p style="margin-top:24px"><a href="<?= e($c['action'][1]) ?>" style="background:#2f7d32;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block"><?= e($c['action'][0]) ?></a></p>
        <?php endif; ?>
      </td></tr>
      <tr><td style="padding:16px 24px;font-size:12px;color:#6b7b6b;border-top:1px solid #e5ece3">This is an automated message from <?= e($site) ?>. Please do not reply.</td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
