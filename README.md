# CommentLocation

一个适用于 Typecho 的评论 IP 归属地插件，用于在评论区域显示访客所在地信息。

## 功能说明

- 自动为评论表增加 `location` 字段
- 首次渲染评论时查询 IP 归属地并写入数据库
- 在主题评论模板中通过 `$comments->location()` 输出位置
- 兼容 PHP 8.1 及以上环境

## 修复内容

这个版本在原插件基础上做了整理和兼容性修复，主要包括：

- 修复 Typecho 动态方法注册方式，确保前端可以正常输出位置
- 修复 PHP 8.x 下的兼容性问题
- 修复空评论表启用时可能报错的问题
- 增加接口失败时的兜底处理

## 安装方法

1. 将插件目录命名为 `CommentLocation`
2. 上传到 Typecho 的 `/usr/plugins/` 目录
3. 在后台启用插件
4. 如果主题需要显示评论位置，请在评论循环中加入：

```php
<?php $comments->location('<span class="vsys">%s</span>'); ?>
```

也可以使用默认输出：

```php
<?php $comments->location(); ?>
```

## 使用说明

- 插件会在评论首次渲染时请求归属地接口，并把结果缓存到数据库
- 已缓存的评论不会重复请求接口
- 如果 IP 无法识别或接口异常，将显示“未知”

## 注意事项

- 插件依赖服务器能够访问 `https://whois.pconline.com.cn`
- 主题必须手动调用 `$comments->location()`，否则前端不会显示位置
- 如果修改插件代码后没有生效，请在 Typecho 后台先禁用再重新启用插件

## 致谢

本项目基于原作者 Ryan 的 `CommentLocation` 插件思路整理和修复而来，原项目地址：

https://github.com/benzBrake/CommentLocation
