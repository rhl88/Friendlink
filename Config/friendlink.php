<?php

return [
    'enable_apply' => true,
    'apply_need_review' => true,
    // 申请检测：开启后提交申请时先 GET 抓取目标站，确认含本站链接才允许入库
    'apply_detect_link' => false,
    'default_status' => 1,
];
