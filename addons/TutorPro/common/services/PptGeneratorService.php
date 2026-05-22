<?php

namespace addons\TutorPro\common\services;

use Yii;

/**
 * PPT生成服务 - 优先使用 Node.js PptxGenJS，回退到 python-pptx
 */
class PptGeneratorService
{
    /**
     * 从教案数据生成PPTX文件
     */
    public static function generate(array $lessonPlan, string $filename): string
    {
        // 优先使用 Node.js PptxGenJS 生成（高质量设计模板）
        try {
            $result = self::generateViaNode($lessonPlan, $filename);
            if ($result) {
                return $result;
            }
        } catch (\Exception $e) {
            Yii::warning('Node.js PPT生成失败，回退到python-pptx: ' . $e->getMessage(), __METHOD__);
        }

        // 回退到 python-pptx 本地生成
        return self::generateLocal($lessonPlan, $filename);
    }

    /**
     * 通过 Node.js PptxGenJS 脚本生成 PPTX
     */
    protected static function generateViaNode(array $lessonPlan, string $filename): string
    {
        $node = self::findNode();
        if (!$node) {
            Yii::warning('未找到 Node.js 环境', __METHOD__);
            return false;
        }

        $tempDir = sys_get_temp_dir();
        $jsonFile = $tempDir . '/ppt_lesson_' . uniqid() . '.json';
        $pptxFile = $tempDir . '/' . $filename . '.pptx';

        file_put_contents($jsonFile, json_encode($lessonPlan, JSON_UNESCAPED_UNICODE));

        $script = dirname(__DIR__, 2) . '/node_scripts/generate-lesson-ppt.js';

        if (!file_exists($script)) {
            @unlink($jsonFile);
            Yii::warning('Node.js 生成脚本不存在: ' . $script, __METHOD__);
            return false;
        }

        // 设置 NODE_PATH 以解析 pptxgenjs
        $nodePath = rtrim(shell_exec('npm root -g 2>/dev/null') ?: '', "\n");
        $envPrefix = $nodePath ? 'NODE_PATH=' . escapeshellarg($nodePath) . ' ' : '';

        $cmd = $envPrefix . escapeshellarg($node) . ' ' . escapeshellarg($script)
             . ' --input ' . escapeshellarg($jsonFile)
             . ' --output ' . escapeshellarg($pptxFile) . ' 2>&1';

        $output = shell_exec($cmd);
        @unlink($jsonFile);

        if (!file_exists($pptxFile) || filesize($pptxFile) < 1000) {
            @unlink($pptxFile);
            throw new \RuntimeException('Node.js PPT生成失败: ' . trim($output));
        }

        Yii::info('Node.js PPT生成成功: ' . $pptxFile, __METHOD__);
        return $pptxFile;
    }

    /**
     * 查找 Node.js 可执行文件
     */
    private static function findNode(): ?string
    {
        $candidates = [
            '/opt/homebrew/bin/node',   // Apple Silicon Homebrew
            '/usr/local/bin/node',       // Intel Homebrew
            '/usr/bin/node',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path) && is_executable($path)) {
                return $path;
            }
        }
        // Try PATH
        $result = shell_exec('which node 2>/dev/null');
        if (!empty($result) && is_executable(trim($result))) {
            return trim($result);
        }
        return null;
    }

    /**
     * 本地 python-pptx 生成（回退方案）
     */
    protected static function generateLocal(array $lessonPlan, string $filename): string
    {
        $slides = QianfanServiceV2::generatePptSlides($lessonPlan);
        if (empty($slides)) {
            throw new \RuntimeException('无法生成幻灯片数据');
        }

        $tempDir = sys_get_temp_dir();
        $jsonFile = $tempDir . '/ppt_slides_' . uniqid() . '.json';
        $pptxFile = $tempDir . '/' . $filename . '.pptx';

        file_put_contents($jsonFile, json_encode($slides, JSON_UNESCAPED_UNICODE));

        $script = dirname(__DIR__, 4) . '/scripts/generate_ppt.py';
        $python = self::findPython();
        $cmd = $python . ' ' . escapeshellarg($script)
             . ' ' . escapeshellarg($jsonFile)
             . ' ' . escapeshellarg($pptxFile) . ' 2>&1';

        $output = shell_exec($cmd);
        @unlink($jsonFile);

        if (!file_exists($pptxFile) || filesize($pptxFile) < 1000) {
            @unlink($pptxFile);
            throw new \RuntimeException('PPT本地生成失败: ' . trim($output));
        }

        return $pptxFile;
    }

    private static function findPython()
    {
        if (PHP_OS_FAMILY === 'Darwin' && php_uname('m') !== 'arm64') {
            $test = shell_exec('/usr/bin/arch -arm64 python3 -c "import pptx" 2>&1');
            if (trim($test ?? '') === '') {
                return '/usr/bin/arch -arm64 python3';
            }
        }
        return 'python3';
    }
}
