<?php

namespace App\Services;

use App\Models\Task;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Reads everything the student sent so the AI can check it:
 *   - code and text files (.php, .js, .py, .html, .css, .sql, .md ...) are read as text
 *   - .zip files are opened and the code files inside them are read
 *   - .docx files: the text of the document is read
 *   - .pdf files and images are sent to the AI as they are (Gemini can read them)
 *   - a public GitHub link is downloaded and its code files are read
 *
 * read() returns:
 *   'text'        => all the readable code/text, one block per file
 *   'attachments' => pdf files and images for the AI [['mime_type' => ..., 'data' => base64]]
 *   'checked'     => names of the files that were read
 *   'skipped'     => names of the files that could not be read, with the reason
 */
class SubmissionReader
{
    /** File types that are read as text. */
    private const TEXT_EXTENSIONS = [
        'php', 'js', 'jsx', 'ts', 'tsx', 'vue', 'py', 'java', 'kt', 'c', 'h', 'cpp', 'cs', 'go', 'rb', 'swift', 'dart',
        'html', 'htm', 'css', 'scss', 'sass', 'less', 'sql', 'json', 'xml', 'yml', 'yaml', 'md', 'txt', 'csv',
        'env.example', 'ini', 'sh', 'bat', 'blade.php', 'ipynb', 'r', 'm', 'gradle', 'properties',
    ];

    /** File types the AI can look at directly. */
    private const ATTACHMENT_TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /** Folders inside projects that are not the student's own code. */
    private const SKIP_FOLDERS = ['node_modules/', 'vendor/', '.git/', 'dist/', 'build/', '.next/', '__pycache__/', 'storage/framework/'];

    // Limits so the request to the free AI stays small enough.
    private const MAX_CHARS_PER_FILE = 20000;
    private const MAX_TOTAL_CHARS = 150000;
    private const MAX_ATTACHMENT_BYTES = 15 * 1024 * 1024;

    private string $text = '';
    private array $attachments = [];
    private int $attachmentBytes = 0;
    private array $checked = [];
    private array $skipped = [];

    public function read(Task $task): array
    {
        // 1) The uploaded files
        foreach ($task->submission_files ?? [] as $file) {
            $path = Storage::disk('public')->path($file['path']);

            if (! is_file($path)) {
                $this->skipped[] = $file['name'].' (file not found)';
                continue;
            }

            $this->readFile($file['name'], $path);
        }

        // 2) A GitHub link
        if ($task->submission_link) {
            $this->readGithubLink($task->submission_link);
        }

        return [
            'text' => $this->text,
            'attachments' => $this->attachments,
            'checked' => $this->checked,
            'skipped' => $this->skipped,
        ];
    }

    /** Decides how to read one file from its extension. */
    private function readFile(string $name, string $path): void
    {
        $extension = $this->extension($name);

        if ($extension === 'zip') {
            $this->readZip($name, $path);
        } elseif ($extension === 'docx') {
            $this->readDocx($name, $path);
        } elseif (isset(self::ATTACHMENT_TYPES[$extension])) {
            $this->addAttachment($name, $path, self::ATTACHMENT_TYPES[$extension]);
        } elseif ($this->isTextFile($name)) {
            $this->addText($name, (string) file_get_contents($path));
        } else {
            $this->skipped[] = $name.' (this file type cannot be read)';
        }
    }

    /** Opens a .zip file and reads the code files inside it. */
    private function readZip(string $zipName, string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->skipped[] = $zipName.' (the PHP zip extension is not enabled)';
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $this->skipped[] = $zipName.' (the zip file could not be opened)';
            return;
        }

        $readCount = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            // Skip folders and library folders.
            if (str_ends_with($name, '/') || $this->inSkippedFolder($name)) {
                continue;
            }

            $extension = $this->extension($name);

            if ($this->isTextFile($name)) {
                $this->addText($zipName.' > '.$name, (string) $zip->getFromIndex($i));
            } elseif ($extension === 'docx' || isset(self::ATTACHMENT_TYPES[$extension])) {
                if ($zip->statIndex($i)['size'] > self::MAX_ATTACHMENT_BYTES) {
                    $this->skipped[] = $zipName.' > '.$name.' (too big)';
                    continue;
                }
                $temp = tempnam(sys_get_temp_dir(), 'sub');
                file_put_contents($temp, (string) $zip->getFromIndex($i));
                $this->readFile($zipName.' > '.$name, $temp);
                @unlink($temp);
            } else {
                $this->skipped[] = $zipName.' > '.$name.' (this file type cannot be read)';
                continue;
            }
            $readCount++;
        }

        $zip->close();

        if ($readCount === 0) {
            $this->skipped[] = $zipName.' (no readable files were found inside)';
        }
    }

    /** Reads the text of a Word (.docx) file. A .docx file is a zip with the text in word/document.xml. */
    private function readDocx(string $name, string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->skipped[] = $name.' (the PHP zip extension is not enabled)';
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $this->skipped[] = $name.' (the Word file could not be opened)';
            return;
        }

        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        // Every paragraph ends with </w:p>, so it becomes a new line.
        $text = strip_tags(str_replace('</w:p>', "\n", $xml));
        $this->addText($name, html_entity_decode($text));
    }

    /** Downloads a public GitHub repository as a zip and reads it. */
    private function readGithubLink(string $link): void
    {
        // Matches links like https://github.com/user/project or https://github.com/user/project/tree/main
        if (! preg_match('#^https?://(www\.)?github\.com/([^/]+)/([^/\#?]+)#i', $link, $match)) {
            $this->readWebLink($link);
            return;
        }

        $owner = $match[2];
        $repo = preg_replace('/\.git$/', '', $match[3]);

        try {
            $response = Http::timeout(30)->withHeaders(['User-Agent' => 'TaskBridge'])
                ->get("https://api.github.com/repos/{$owner}/{$repo}/zipball");
        } catch (\Exception $e) {
            $this->skipped[] = $link.' (GitHub could not be reached)';
            return;
        }

        if ($response->failed()) {
            $this->skipped[] = $link.' (the repository is private or does not exist)';
            return;
        }

        if (strlen($response->body()) > 30 * 1024 * 1024) {
            $this->skipped[] = $link.' (the repository is too big to check, more than 30 MB)';
            return;
        }

        // Save the zip for a moment, read it, then delete it.
        $tempFile = tempnam(sys_get_temp_dir(), 'repo');
        file_put_contents($tempFile, $response->body());
        $this->readZip('GitHub '.$owner.'/'.$repo, $tempFile);
        @unlink($tempFile);
    }

    /** Opens any public link: a web page, a file, or a Google Drive / Docs share link. */
    private function readWebLink(string $link): void
    {
        $url = $this->directUrl($link);

        try {
            // Follow redirects by hand, so every address is checked first.
            for ($step = 0; $step < 5; $step++) {
                $parts = parse_url($url);
                $scheme = strtolower($parts['scheme'] ?? '');
                $host = $parts['host'] ?? '';
                $ip = gethostbyname($host);

                // Never let a link reach the server itself or a private network.
                if (! in_array($scheme, ['http', 'https'], true)
                    || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    $this->skipped[] = $link.' (this address is not allowed or does not exist)';
                    return;
                }

                $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
                $response = Http::timeout(30)
                    ->withHeaders(['User-Agent' => 'TaskBridge'])
                    ->withOptions([
                        'allow_redirects' => false,
                        'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                        'progress' => function ($total, $done) {
                            if ($done > self::MAX_ATTACHMENT_BYTES) {
                                throw new \RuntimeException('too big');
                            }
                        },
                    ])
                    ->get($url);

                if (! $response->redirect()) {
                    break;
                }
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(
                    new \GuzzleHttp\Psr7\Uri($url),
                    new \GuzzleHttp\Psr7\Uri($response->header('Location'))
                );
            }
        } catch (\Exception $e) {
            $this->skipped[] = $link.' (the link could not be opened or is too big)';
            return;
        }

        if (! $response->successful()) {
            $this->skipped[] = $link.' (the link is private or does not work)';
            return;
        }

        $body = $response->body();
        $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));

        // A file that came from the link: find its type and read it like an upload.
        $extension = array_search($type, self::ATTACHMENT_TYPES, true) ?: null;
        if (str_starts_with($body, '%PDF')) {
            $extension = 'pdf';
        } elseif (str_starts_with($body, "PK\x03\x04")) {
            $extension = str_contains($body, 'word/document.xml') ? 'docx' : 'zip';
        }

        if ($extension) {
            $temp = tempnam(sys_get_temp_dir(), 'link');
            file_put_contents($temp, $body);
            $this->readFile('link.'.$extension, $temp);
            @unlink($temp);
            return;
        }

        if ($type === 'text/html') {
            $body = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $body);
            $body = html_entity_decode(strip_tags($body));
            $body = preg_replace('/\s+/', ' ', $body);
            // A login page or a page built only with JavaScript has almost no text.
            if (strlen(trim($body)) < 200) {
                $this->skipped[] = $link.' (no readable content: it may need a login or be built with JavaScript)';
                return;
            }
        } elseif (! str_starts_with($type, 'text/') && $type !== 'application/json') {
            $this->skipped[] = $link.' (this file type cannot be read)';
            return;
        }

        $this->addText('Link: '.$link, $body);
    }

    /** Turns a Google share link into a link that gives the file itself. */
    private function directUrl(string $link): string
    {
        if (preg_match('#drive\.google\.com/(file/d/|open\?id=)([\w-]+)#', $link, $m)) {
            return 'https://drive.google.com/uc?export=download&id='.$m[2];
        }
        if (preg_match('#docs\.google\.com/(document|presentation|spreadsheets)/d/([\w-]+)#', $link, $m)) {
            return "https://docs.google.com/{$m[1]}/d/{$m[2]}/export?format=pdf";
        }

        return $link;
    }

    /** Adds the text of one file, cut to the limits. */
    private function addText(string $name, string $content): void
    {
        if (strlen($this->text) >= self::MAX_TOTAL_CHARS) {
            $this->skipped[] = $name.' (the size limit for one review was reached)';
            return;
        }

        $content = trim($content);
        if ($content === '') {
            $this->skipped[] = $name.' (empty file)';
            return;
        }

        if (strlen($content) > self::MAX_CHARS_PER_FILE) {
            $content = substr($content, 0, self::MAX_CHARS_PER_FILE)."\n... (the rest of the file was cut)";
        }

        $this->text .= "\n===== FILE: {$name} =====\n{$content}\n";
        $this->checked[] = $name;
    }

    /** Adds a PDF or an image that the AI will look at. */
    private function addAttachment(string $name, string $path, string $mimeType): void
    {
        $size = filesize($path);

        if ($this->attachmentBytes + $size > self::MAX_ATTACHMENT_BYTES) {
            $this->skipped[] = $name.' (the size limit for PDF files and images was reached)';
            return;
        }

        $this->attachments[] = [
            'mime_type' => $mimeType,
            'data' => base64_encode((string) file_get_contents($path)),
        ];
        $this->attachmentBytes += $size;
        $this->checked[] = $name;
    }

    private function isTextFile(string $name): bool
    {
        $lower = strtolower(basename($name));

        foreach (self::TEXT_EXTENSIONS as $extension) {
            if (str_ends_with($lower, '.'.$extension)) {
                return true;
            }
        }

        // Files without an extension that are usually code, e.g. "Dockerfile"
        return in_array($lower, ['dockerfile', 'makefile', 'readme', '.htaccess'], true);
    }

    private function inSkippedFolder(string $name): bool
    {
        foreach (self::SKIP_FOLDERS as $folder) {
            if (str_contains($name, $folder)) {
                return true;
            }
        }

        return false;
    }

    private function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }
}
