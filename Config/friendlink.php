<?php

return [
    'enable_apply' => true,
    'apply_need_review' => true,
    // 申请检测：开启后提交申请时先 GET 抓取目标站，确认含本站链接才允许入库
    'apply_detect_link' => false,
    'default_status' => 1,
    // 申请通知：前台新申请（需审核）时发邮件到站长通知邮箱
    'apply_notify_enable' => false,
    'apply_notify_email' => '',
];
