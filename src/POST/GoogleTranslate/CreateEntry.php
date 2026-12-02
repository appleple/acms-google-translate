<?php

namespace Acms\Plugins\GoogleTranslate\POST\GoogleTranslate;

use DB;
use SQL;
use App;
use ACMS_POST_Entry_Duplicate;
use ACMS_RAM;
use Acms\Services\Facades\Common;
use Acms\Services\Facades\Logger;
use Acms\Services\Unit\Contracts\Model;

class CreateEntry extends ACMS_POST_Entry_Duplicate
{
    /**
     * @var \Acms\Plugins\GoogleTranslate\Engine
     */
    protected $engine;

    /**
     * @return \Field
     */
    public function post()
    {
        $targetBid = (int)$this->Post->get('target_bid');
        $originalEid = (int)$this->Post->get('original_eid');
        $doGoogleTranslate = $this->Post->get('do_google_translate') === '1';
        $this->Post->set('backend', true);
        $this->engine = App::make('google_translate.engine');
        $duplicate = App::make('google_translate.duplicate');

        try {
            $this->customValidate($targetBid, $originalEid);
        } catch (\Exception $e) {
            Logger::notice('【GoogleTranslate plugin】エントリーの複製または翻訳に失敗しました。', Common::exceptionArray($e));
            $this->addError($e->getMessage());
            return $this->Post;
        }
        try {
            $DB = DB::singleton(dsn());
            $newEid = $DB->query(SQL::nextval('entry_id', dsn()), 'seq');
            if ($this->requiresApproval()) {
                $duplicate->approvalDupe($originalEid, $newEid, $targetBid);
            } else {
                $duplicate->dupe($originalEid, $newEid, $targetBid);
            }
            $this->createGoogleTranslateMetaData($originalEid, $newEid, $targetBid);
            $this->fixCategory($newEid, $this->getCategoryId(), $targetBid);

            if ($doGoogleTranslate) {
                $this->googleTranslate($targetBid, $newEid);
            }
            Logger::info('【GoogleTranslate plugin】エントリーの複製または翻訳に成功しました。', [
                'originalEntryId' => $originalEid,
                'createdEntryId' => $newEid,
                'blogId' => $targetBid,
                'translate' => $doGoogleTranslate ? 'yes' : 'no',
            ]);
        } catch (\Exception $e) {
            Logger::notice('【GoogleTranslate plugin】エントリーの複製または翻訳に失敗しました。', Common::exceptionArray($e));
            $this->addError($e->getMessage());
        }
        return $this->Post;
    }

    /**
     * @param int $targetBid
     * @param int $newEid
     */
    protected function googleTranslate($targetBid, $newEid)
    {
        $code = $this->engine->getTargetLangCode(BID, $targetBid);

        $entry = $this->engine->getEntryData($newEid);
        $targetField = $this->engine->getTranslationFieldFromEid($newEid);
        $entryInfo = $this->engine->buildEntryData($entry, $targetField);

        $googleTranslate = App::make('google_translate.google.translate');
        $googleTranslate->setTargetLanguage($code);
        $googleTranslate->addText('title', $entryInfo['title']);
        $this->addToTranslationUnits($entryInfo['units'], $googleTranslate);

        foreach ($entryInfo['fields'] as $i => $field) {
            foreach ($field['value'] as $j => $value) {
                $googleTranslate->addText($field['key'] . '_' . $i . '_' . $j, $value);
            }
        }
        $googleTranslate->translate();

        $entryInfo['title'] = $googleTranslate->getText('title');
        $this->getTranslationUnits($entryInfo['units'], $googleTranslate);

        foreach ($entryInfo['fields'] as $i => &$field) {
            $temp = [];
            foreach ($field['value'] as $j => $value) {
                // 空の値は翻訳の対象外（getText は false を返す）。値の数と順序を保つため、空のまま残す
                $translated = $googleTranslate->getText($field['key'] . '_' . $i . '_' . $j);
                $temp[] = $translated === false ? $value : $translated;
            }
            $field['value'] = $temp;
        }

        $import = App::make('google_translate.import');
        $units = $entryInfo['units'];
        unset($entryInfo['units']);
        $import->import($newEid, json_encode($entryInfo), $units);
    }

    /**
     * @param \Acms\Services\Unit\UnitCollection $units
     * @param $googleTranslate
     */
    protected function addToTranslationUnits($units, $googleTranslate)
    {
        $units->walk(function (Model $unit, $i) use ($googleTranslate) {
            $type = $unit->getUnitType();
            $attr = $unit->getAttributes();
            switch ($type) {
                case 'block-editor':
                    $googleTranslate->addHtml('unit_block_editor_' . $i, $attr['html'] ?? '');
                    break;
                case 'text':
                    $text = $attr['text_text'] ?? '';
                    $tagType = $this->getTextUnitFormat($attr['text_tag'] ?? '');
                    if ($tagType === 'html') {
                        $googleTranslate->addHtml('unit_text_' . $i, $this->newLineEscape($text));
                    } elseif ($tagType === 'text') {
                        $googleTranslate->addText('unit_text_' . $i, $text);
                    }
                    break;
                case 'table':
                    $googleTranslate->addHtml('unit_table_' . $i, $attr['table_source'] ?? '');
                    break;
                case 'media':
                    $caption = $unit->getCaptions()[0] ?? '';
                    $alt = $unit->getField3() ?? '';
                    $googleTranslate->addText('unit_caption_' . $i, $caption);
                    $googleTranslate->addText('unit_alt_' . $i, $alt);
                    break;
                case 'image':
                    $googleTranslate->addText('unit_caption_' . $i, $attr['image_caption'] ?? '');
                    $googleTranslate->addText('unit_alt_' . $i, $attr['image_alt'] ?? '');
                    break;
                case 'file':
                    $googleTranslate->addText('unit_caption_' . $i, $attr['file_caption'] ?? '');
                    break;
            }
        });
    }

    /**
     * @param $units
     * @param $googleTranslate
     */
    protected function getTranslationUnits(&$units, $googleTranslate)
    {
        $units->walk(function (Model $unit, $i) use ($googleTranslate) {
            $type = $unit->getUnitType();
            $attr = $unit->getAttributes();

            switch ($type) {
                case 'block-editor':
                    $unit->setField1($googleTranslate->getHtml('unit_block_editor_' . $i));
                    break;
                case 'text':
                    $tagType = $this->getTextUnitFormat($attr['text_tag'] ?? '');
                    if ($tagType === 'html') {
                        $unit->setField1($this->newLineUnEscape($googleTranslate->getHtml('unit_text_' . $i)));
                    } elseif ($tagType === 'text') {
                        $unit->setField1($googleTranslate->getText('unit_text_' . $i));
                    }
                    break;
                case 'table':
                    $unit->setField1($googleTranslate->getHtml('unit_table_' . $i));
                    break;
                case 'media':
                    $unit->setField2($googleTranslate->getText('unit_caption_' . $i));
                    $unit->setField3($googleTranslate->getText('unit_alt_' . $i));
                    break;
                case 'image':
                    $unit->setCaption($googleTranslate->getText('unit_caption_' . $i));
                    $unit->setAlt($googleTranslate->getText('unit_alt_' . $i));
                    break;
                case 'file':
                    $unit->setCaption($googleTranslate->getText('unit_caption_' . $i));
                    break;
            }
        });
    }

    /**
     * @param $tag
     * @return string
     */
    protected function getTextUnitFormat($tag)
    {
        if (in_array($tag, ['pre'], true)) {
            return 'none';
        }
        if (in_array($tag, ['none', 'wysiwyg', 'p'], true)) {
            return 'html';
        }
        return 'text';
    }

    /**
     * @param $txt
     * @return string
     */
    protected function newLineEscape($txt)
    {
        return preg_replace('/(\n|\r\n|\r)/u', '<br class="google-translate-br">', $txt);
    }

    /**
     * @param $txt
     * @return string
     */
    protected function newLineUnEscape($txt)
    {
        return preg_replace('@<br class="google-translate-br">@u', PHP_EOL, $txt);
    }


    /**
     * @param int $eid
     * @param int $cid
     * @param int $targetBid
     */
    protected function fixCategory($eid, $cid, $targetBid)
    {
        if ($targetCid = $this->engine->checkCategory($cid, $targetBid)) {
            $sql = SQL::newUpdate('entry');
            $sql->addUpdate('entry_category_id', $targetCid);
            $sql->addWhereOpr('entry_id', $eid);
            DB::query($sql->get(dsn()), 'exec');
        }
    }

    /**
     * @param int $originalEid
     * @param int $newEid
     * @param int $targetBid
     */
    protected function createGoogleTranslateMetaData($originalEid, $newEid, $targetBid)
    {
        $sql = SQL::newSelect('google_translate_entry');
        $sql->addWhereOpr('base_entry_id', $originalEid);
        $sql->addWhereOpr('relation_eid', $originalEid);
        $sql->addWhereOpr('relation_bid', BID);
        $original = DB::query($sql->get(dsn()), 'row');

        if (!$original) {
            $sql = SQL::newInsert('google_translate_entry');
            $sql->addInsert('base_entry_id', $originalEid);
            $sql->addInsert('relation_eid', $originalEid);
            $sql->addInsert('relation_bid', BID);
            $sql->addInsert('status', 'original');
            DB::query($sql->get(dsn()), 'exec');
        }

        $sql = SQL::newInsert('google_translate_entry');
        $sql->addInsert('base_entry_id', $originalEid);
        $sql->addInsert('relation_eid', $newEid);
        $sql->addInsert('relation_bid', $targetBid);
        $sql->addInsert('status', 'candidate');
        DB::query($sql->get(dsn()), 'exec');
    }

    /**
     * @param int $targetBid
     * @param int $originalEid
     */
    protected function customValidate($targetBid, $originalEid)
    {
        if (empty($targetBid)) {
            throw new \RuntimeException('対応ブログが指定されていません');
        }
        if (empty($originalEid)) {
            throw new \RuntimeException('エントリーが指定されていません。');
        }
        if (BID != ACMS_RAM::entryBlog($originalEid)) {
            throw new \RuntimeException('不正なブログからの操作です。');
        }
        $this->authorize($originalEid);
        if (!$this->validate($originalEid)) {
            throw new \RuntimeException('エントリーを複製する権限がありません。');
        }
        if ($this->engine->checkCategory($this->getCategoryId(), $targetBid) === false) {
            throw new \RuntimeException('同じコードのカテゴリーがありません。もしくは、カテゴリのカスタムフィールドで例外設定をしてください。');
        }
    }

    /**
     * 元のエントリーを複製してよいユーザーか確かめる。許可されなければ例外を投げる。
     *
     * 権限の判定は、ログイン中のユーザーと所属ブログの定数（SUID / SBID）に依存し、テストごとに
     * 変えられないため、差し替えられるメソッドにしている。
     *
     * @param int $originalEid
     * @throws \RuntimeException
     */
    protected function authorize($originalEid): void
    {
        if (roleAvailableUser()) {
            if (!roleAuthorization('entry_edit', BID, $originalEid)) {
                throw new \RuntimeException('不正なアクセスです。');
            }
            return;
        }
        if (sessionWithCompilation(BID, false)) {
            return;
        }
        if (!sessionWithContribution(BID, false)) {
            throw new \RuntimeException('不正なアクセスです。');
        }
        if ($this->getUserId() <> ACMS_RAM::entryUser($originalEid) && !enableApproval(BID, $this->getCategoryId())) {
            throw new \RuntimeException('不正なアクセスです。');
        }
    }

    /**
     * 複製に承認が必要か（承認フローが有効で、ログイン中のユーザーが承認者ではない）。
     *
     * @return bool
     */
    protected function requiresApproval(): bool
    {
        $categoryId = $this->getCategoryId();
        return enableApproval(BID, $categoryId) && !sessionWithApprovalAdministrator(BID, $categoryId);
    }

    /**
     * 開いているカテゴリーの ID。
     *
     * 定数 CID はプロセスで一度しか決まらず、テストごとに変えられないため、差し替えられるメソッドにしている。
     *
     * @return int|null
     */
    protected function getCategoryId(): ?int
    {
        return CID;
    }

    /**
     * ログイン中のユーザーの ID。
     *
     * 定数 SUID はプロセスで一度しか決まらず、テストごとに変えられないため、差し替えられるメソッドにしている。
     *
     * @return int|null
     */
    protected function getUserId(): ?int
    {
        return SUID;
    }
}
