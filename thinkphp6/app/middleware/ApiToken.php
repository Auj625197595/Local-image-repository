<?php
declare(strict_types=1);

namespace app\middleware;

use think\Request;
use think\Response;

/**
 * API Token 鉴权：从 X-Api-Token 请求头（或 token 参数）读取并比对配置。
 * 用于备份 / 回传等敏感接口。
 */
class ApiToken
{
    public function handle(Request $request, \Closure $next)
    {
        // 放行 CORS 预检，避免 OPTIONS 被 Token 校验拦下
        if (strtoupper($request->method()) === 'OPTIONS') {
            return $next($request);
        }

        $expected = (string) (config('imagebed.api_token') ?? '');
        if ($expected === '') {
            return json_err('服务端未配置 api_token', 1, 500);
        }

        $got = $request->header('x-api-token', (string) $request->param('token', ''));
        if (!hash_equals($expected, (string) $got) || $got === '') {
            return json_err('API Token 无效', 1, 401);
        }

        return $next($request);
    }
}
