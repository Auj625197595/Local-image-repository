<?php
// +----------------------------------------------------------------------
// | 应用公共函数
// +----------------------------------------------------------------------

/**
 * 成功 JSON 响应
 */
function json_ok($data = null, string $message = 'ok')
{
    return json([
        'code'    => 0,
        'message' => $message,
        'data'    => $data,
    ]);
}

/**
 * 失败 JSON 响应
 */
function json_err(string $message, int $code = 1, int $httpStatus = 400, $data = null)
{
    return json([
        'code'    => $code,
        'message' => $message,
        'data'    => $data,
    ], $httpStatus);
}
