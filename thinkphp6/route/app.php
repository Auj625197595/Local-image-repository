<?php
// +----------------------------------------------------------------------
// | 路由
// +----------------------------------------------------------------------
use think\facade\Route;
use app\middleware\ApiToken;

// ===== API：上传 / 访问统计 =====
Route::group('api', function () {
    // 上传（公开；如需限制可在此加中间件）
    Route::post('upload', 'Upload/index');
})->allowCrossDomain([
    'Access-Control-Allow-Origin'  => '*',
    'Access-Control-Allow-Headers' => 'X-Api-Token, Content-Type',
    'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
]);

// ===== API：备份 / 回传（强制 Token 鉴权）=====
Route::group('api', function () {
    Route::get ('backup/list', 'Backup/list');
    Route::post('backup/done', 'Backup/done');
    Route::post('restore',     'Restore/index');
})
    ->middleware(ApiToken::class)
    ->allowCrossDomain([
        'Access-Control-Allow-Origin'  => '*',
        'Access-Control-Allow-Headers' => 'X-Api-Token, Content-Type',
        'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
    ]);

// ===== 伪静态访问图片：GET /<rel_path> =====
// rel_path 含斜杠，用 .+ 捕获；必须放最后，避免吞掉上面的路由
Route::get(':relPath', 'Access/show')->pattern(['relPath' => '.+']);
