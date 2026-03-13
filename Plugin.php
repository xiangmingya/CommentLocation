<?php

/**
 * 输出评论 IP 定位
 *
 * @package CommentLocation
 * @author 湘铭
 * @version 1.0.3
 * @link https://github.com/xiangmingya/CommentLocation
 */

class CommentLocation_Plugin implements Typecho_Plugin_Interface
{
    /**
     * 插件启用函数
     * @return void
     */
    public static function activate()
    {
        $db = Typecho_Db::get();
        $prefix = $db->getPrefix();
        $row = $db->fetchRow($db->select()->from('table.comments')->page(1, 1));
        if (!is_array($row) || !array_key_exists('location', $row)) {
            $db->query('ALTER TABLE `' . $prefix . 'comments` ADD `location` varchar(511) DEFAULT null;');
        }
        Typecho_Plugin::factory('Widget_Comments_Archive')->callLocation = [__CLASS__, 'render'];
    }

    /**
     * 插件禁用函数
     *
     * @return string
     * @throws Typecho_Db_Exception
     */
    public static function deactivate()
    {
        if (Helper::options()->plugin('CommentLocation')->isDrop == 0) {
            $db = Typecho_Db::get();
            $prefix = $db->getPrefix();
            try {
                $db->query('ALTER TABLE `' . $prefix . 'comments` DROP `location`;');
            } catch (Exception $e) {
                self::log($e->getMessage(), 'error');
            }
            return _t("如果无法清除数据，请检查 history.log");
        }
    }

    /**
     * 获取插件配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form 配置面板
     * @return void
     * @throws Typecho_Db_Exception
     * @throws Typecho_Exception
     */
    public static function config(Typecho_Widget_Helper_Form $form)
    {
        $isDrop = new Typecho_Widget_Helper_Form_Element_Radio(
            'isDrop',
            array('0' => _t('删除'), '1' => _t('不删除')),
            '1',
            _t('彻底卸载(<b style="color:red">请慎重选择</b>)'),
            _t('请选择是否在禁用插件时，清除数据')
        );
        $form->addInput($isDrop);
    }

    /**
     * 个人用户的配置面板
     *
     * @access public
     * @param Typecho_Widget_Helper_Form $form
     * @return void
     */
    public static function personalConfig(Typecho_Widget_Helper_Form $form)
    {
    }

    public static function render($archive, $args = null)
    {
        $archive = $archive === null ? Typecho_Widget::widget('Widget_Comments_Archive') : $archive;
        $template = '%s';
        if (is_array($args) && isset($args[0]) && is_string($args[0]) && $args[0] !== '') {
            $template = $args[0];
        } elseif (is_string($args) && $args !== '') {
            $template = $args;
        }
        $db = Typecho_Db::get();
        $prefix = $db->getPrefix();
        $coid = (int) $archive->coid;
        $result = $db->fetchRow(
            $db->select('location')
                ->from('table.comments')
                ->where('coid = ?', $coid)
                ->where('location IS NOT NULL')
                ->limit(1)
        );
        $location = null;
        if ($result) {
            $location = @unserialize($result['location']);
            if (!is_array($location)) {
                $location = ['addr' => (string) $result['location']];
            }
        } else {
            if (!filter_var($archive->ip, FILTER_VALIDATE_IP)) {
                self::updateLocation($archive->coid, ["addr" => "未知"]);
                echo _t($template, "未知");
                return;
            }
            try {
                $location = self::getLocationFromAPI($archive->ip);
                if ($location) {
                    self::updateLocation($archive->coid, $location);
                } else {
                    $location = ['addr' => '未知'];
                    self::updateLocation($archive->coid, $location);
                }
            } catch (Exception $e) {
                self::log("IP: {$archive->ip} - " . $e->getMessage(), 'error');
                $location = ['addr' => '未知'];
                self::updateLocation($archive->coid, $location);
            }
        }
        if (!is_array($location)) {
            $location = ['addr' => '未知'];
        }

        $locationText = empty($location['pro'])
            ? ($location['addr'] ?? '未知')
            : trim(($location['pro'] ?? '') . ($location['city'] ?? ''));

        if ($locationText === '') {
            $locationText = $location['addr'] ?? '未知';
        }

        echo _t($template, $locationText);
    }

    /**
     * 从API获取位置信息
     */
    private static function getLocationFromAPI($ip)
    {
        $apis = [
            "https://api.songzixian.com/api/ip?dataSource=generic_ip&ip=" . urlencode($ip),
            "https://apimobile.meituan.com/locate/v2/ip/loc?rgeo=true&ip=" . urlencode($ip)
        ];

        $mh = curl_multi_init();
        $handles = [];

        foreach ($apis as $url) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_multi_add_handle($mh, $ch);
            $handles[] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            curl_multi_select($mh);
        } while ($running > 0);

        foreach ($handles as $i => $ch) {
            $response = curl_multi_getcontent($ch);
            if ($response) {
                $result = $i == 0 ? self::parseSongzixian($response) : self::parseMeituan($response);
                if ($result) {
                    curl_multi_remove_handle($mh, $ch);
                    curl_close($ch);
                    curl_multi_close($mh);
                    return $result;
                }
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return null;
    }

    private static function parseSongzixian($response)
    {
        $data = json_decode($response, true);
        if ($data && $data['code'] == 200 && isset($data['data'])) {
            $d = $data['data'];
            $addr = trim(($d['province'] ?? '') . ($d['city'] ?? '') . ($d['district'] ?? ''));
            return $addr ? ['addr' => $addr] : null;
        }
        return null;
    }

    private static function parseMeituan($response)
    {
        $data = json_decode($response, true);
        if ($data && isset($data['data'])) {
            $d = $data['data'];
            $addr = trim(($d['province'] ?? '') . ($d['city'] ?? '') . ($d['district'] ?? ''));
            return $addr ? ['addr' => $addr] : null;
        }
        return null;
    }

    /**
     * 更新评论定位
     *
     * @param int $coid 评论 ID
     * @param $location 定位
     * @return bool
     */
    public static function updateLocation(int $coid, $location)
    {
        $db = Typecho_Db::get();
        $location = is_array($location) ? serialize($location) : $location;
        $result = $db->fetchAll($db->select('coid')->from('table.comments')->where('table.comments.coid = ?', $coid));
        if (is_array($result) && count($result)) {
            $updateQuery = $db->update('table.comments')->rows(array('location' => $location))->where('coid = ?', $coid);
            return $db->query($updateQuery) > 0;
        }
        return false;
    }

    /**
     * 写入日志
     * @param mixed $log
     * @param string $type
     */
    public static function log($log, $type = 'info')
    {
        $logLine = _t("[%s][%s] %s\n", date('Y-m-d H:i:s'), strtoupper($type), $log);
        $logFile = Helper::options()->pluginDir('CommentLocation/history.log');
        file_put_contents($logFile, $logLine, FILE_APPEND);
    }
}
