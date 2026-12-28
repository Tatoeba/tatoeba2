<?php
namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Test\TestCase\Controller\TatoebaControllerTestTrait;
use App\Test\TestCase\SearchMockTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Helmich\JsonAssert\JsonAssertions;

class SentencesControllerTest extends TestCase {
    use IntegrationTestTrait;
    use JsonAssertions;
    use TatoebaControllerTestTrait;
    use SearchMockTrait;

    public array $fixtures = [
        'app.Sentences',
        'app.Users',
        'app.UsersLanguages',
        'app.SentencesSentencesLists',
        'app.Languages',
        'app.Links',
        'app.PrivateMessages',
        'app.ReindexFlags',
        'app.Audios',
        'app.DisabledAudios',
        'app.Transcriptions',
        'app.Contributions',
        'app.Tags',
        'app.TagsSentences',
        'app.UsersSentences',
        'app.SentenceComments',
        'app.FavoritesUsers',
        'app.SentencesLists',
        'app.WikiArticles',
    ];

    public function setUp(): void {
        parent::setUp();
        Configure::write('Search.enabled', false);
    }

    public static function accessesProvider() {
        return [
            // url; user; is accessible or redirection url
            [ '/en/sentences/show/1', null, true ],
            [ '/en/sentences/show/1', 'contributor', true ],
            [ '/en/sentences/show/1', 'admin', true ],
            [ '/gos/sentences/show/1', null, true ],
            [ '/en/sentences/show', null, 302 ],
            [ '/en/sentences/show/random', null, 302 ],
            [ '/en/sentences/show/fra', null, true ], // "random sentence disabled" page
            [ '/en/sentences/show/9999999999', null, true ],
            [ '/en/sentences/go_to_sentence?sentence_id=2', null, '/en/sentences/show/2' ],
            [ '/en/sentences/go_to_sentence?sentence_id=2', 'contributor', '/en/sentences/show/2' ],
            [ '/en/sentences/go_to_sentence?sentence_id=', null, '/en/sentences/show/random' ],
            [ '/en/sentences/add', null, '/en/users/login?redirect=%2Fen%2Fsentences%2Fadd' ],
            [ '/en/sentences/add', 'contributor', true ],
            [ '/en/sentences/delete/1', null, '/en/users/login?redirect=%2Fen%2Fsentences%2Fdelete%2F1' ],
            [ '/en/sentences/delete/1', 'contributor', '/en/sentences/show/1' ],
            [ '/en/sentences/delete/1', 'admin', '/en/sentences/show/1' ],
            [ '/en/sentences/index', null, true ],
            [ '/en/sentences/index', 'contributor', true ],
            [ '/en/sentences/search', null, true ], // "search disabled" page
            [ '/en/sentences/advanced_search', null, true ],
            [ '/en/sentences/advanced_search', 'contributor', true ],
            [ '/en/sentences/show_all_in/eng/none', null, true ],
            [ '/en/sentences/show_all_in/eng/none', 'contributor', true ],
            [ '/en/sentences/of_user/contributor', null, true ],
            [ '/en/sentences/of_user/contributor', 'contributor', true ],
            [ '/en/sentences/of_user/contributor/fra', null, true ],
            [ '/en/sentences/of_user/nonexistent/fra', null, true ],
            [ '/en/sentences/import', null, '/en/users/login?redirect=%2Fen%2Fsentences%2Fimport' ],
            [ '/en/sentences/import', 'contributor', '/en' ],
            [ '/en/sentences/import', 'advanced_contributor', '/en' ],
            [ '/en/sentences/import', 'corpus_maintainer', '/en' ],
            [ '/en/sentences/import', 'admin', true ],
            [ '/en/sentences/with_audio', null, '/en/audio/index' ],
            [ '/en/sentences/with_audio', 'contributor', '/en/audio/index' ],
            [ '/en/sentences/with_audio/spa', null, '/en/audio/index/spa' ],
        ];
    }

    /**
     * @dataProvider accessesProvider
     */
    public function testControllerAccess($url, $user, $response) {
        $this->assertAccessUrlAs($url, $user, $response);
    }

    public static function ajaxAccessesProvider() {
        return [
            [ '/en/sentences/adopt/14', null, false ],
            [ '/en/sentences/adopt/14', 'contributor', true ],
            [ '/en/sentences/let_go/19', null, false ],
            [ '/en/sentences/let_go/19', 'contributor', true ],
            [ '/en/sentences/random/und', null, true ],
            [ '/en/sentences/random/und', 'contributor', true ],
            [ '/en/sentences/random/fra', null, true ],
            [ '/en/sentences/random/fra', 'contributor', true ],
            [ '/en/sentences/get_neighbors_for_ajax/1/eng', null, true ],
            [ '/en/sentences/get_neighbors_for_ajax/1/eng', 'contributor', true ],
            [ '/en/sentences/add_an_other_sentence', null, false ],
            [ '/en/sentences/add_an_other_sentence', 'contributor', true],
        ];
    }

    private function addSentencesOfUser($userId, $nbSentences) {
        $newSentences = array();
        for ($i = 1; $i <= $nbSentences; $i++) {
            $newSentences[] = [
                'lang' => 'eng',
                'text' => "Ay ay ay $i.",
                'user_id' => $userId,
            ];
            $newSentences[] = [
                'lang' => 'eng',
                'text' => "Oy oy oy $i.",
                'user_id' => 1,
            ];
        }
        $sentences = $this->fetchTable('Sentences');
        $entities = $sentences->newEntities($newSentences);
        $sentences->saveMany($entities);

        return $sentences->find()->where(['user_id' => $userId])->count();
    }

    /**
     * @dataProvider ajaxAccessesProvider
     */
    public function testControllerAjaxNonAngularAccess($url, $user, $response) {
        $this->assertAjaxAccessUrlAs($url, $user, $response);
    }

    /**
     * @dataProvider ajaxAccessesProvider
     */
    public function testControllerAjaxAngularAccess($url, $user, $response) {
        $this->addHeader('Accept', 'application/json');
        $this->assertAjaxAccessUrlAs($url, $user, $response);
    }

    public static function addSentenceProvider () {
        return [
            'as guest' => [
                null,
                ['value' => 'test', 'selectedLang' => 'eng'],
                'assertResponseError'
            ],
            'as member' => [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'eng'],
                'assertResponseOk'
            ],
            'with license' => [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'eng', 'sentenceLicense' => 'CC BY 2.0 FR'],
                'assertResponseOk'
            ],
            'user without profile language' => [
                'admin',
                ['value' => 'SPAM', 'selectedLang' => 'eng'],
                'assertResponseEmpty'
            ],
            'as member but no value' => [
                'contributor',
                ['selectedLang' => 'eng'],
                'assertResponseEmpty'
            ],
            'as member but empty value' => [
                'contributor',
                ['value' => '', 'selectedLang' => 'eng'],
                'assertResponseEmpty'
            ],
            'as member but no selectedLang' => [
                'contributor',
                ['value' => 'test'],
                'assertResponseEmpty'
            ],
            'as member but empty selectedLang' => [
                'contributor',
                ['value' => 'test', 'selectedLang' => ''],
                'assertResponseEmpty'
            ],
        ];
    }

    /**
     * @dataProvider addSentenceProvider
     */
    public function testAddSentence($user, $data, $assertion) {
        if ($user) {
            $this->logInAs($user);
        }
        $this->ajaxPost('/ja/sentences/add_an_other_sentence', $data);
        $this->$assertion();
    }

    public static function addSentenceWithLicenseProvider() {
        return [
            'user cannot choose license, submits no license' =>
            [
                'corpus_maintainer',
                ['value' => 'test', 'selectedLang' => 'jpn'],
                'CC BY 2.0 FR'
            ],
            'user cannot choose license, submits wrong license' =>
            [
                'corpus_maintainer',
                ['value' => 'test', 'selectedLang' => 'jpn', 'sentenceLicense' => 'CC0 1.0'],
                null
            ],
            'user cannot choose license, submits invalid license' =>
            [
                'corpus_maintainer',
                ['value' => 'test', 'selectedLang' => 'jpn', 'sentenceLicense' => 'xyz'],
                null
            ],
            'user cannot choose license, submits empty license' =>
            [
                'corpus_maintainer',
                ['value' => 'test', 'selectedLang' => 'jpn', 'sentenceLicense' => ''],
                'CC BY 2.0 FR'
            ],
            'user cannot choose license, submits default license' =>
            [
                'corpus_maintainer',
                ['value' => 'test', 'selectedLang' => 'jpn', 'sentenceLicense' => 'CC BY 2.0 FR'],
                'CC BY 2.0 FR'
            ],
            'user can choose license, submits no license' =>
            [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'fra'],
                'CC BY 2.0 FR'
            ],
            'user can choose license, submits invalid license' =>
            [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'fra', 'sentenceLicense' => 'xyz'],
                null
            ],
            'user can choose license, submits empty license' =>
            [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'fra', 'sentenceLicense' => ''],
                'CC BY 2.0 FR'
            ],
            'user can choose license, submits valid license' =>
            [
                'contributor',
                ['value' => 'test', 'selectedLang' => 'fra', 'sentenceLicense' => 'CC0 1.0'],
                'CC0 1.0'
            ],
        ];
    }

    /**
     * @dataProvider addSentenceWithLicenseProvider
     */
    public function testAddSentence_WithLicense($user, $data, $expectedLicense) {
        $this->logInAs($user);
        $this->addHeader('Accept', 'application/json');
        $this->ajaxPost('/ja/sentences/add_an_other_sentence', $data);

        $response = json_decode($this->_response->getBody());
        if ($expectedLicense) {
            $sentences = $this->fetchTable('Sentences');
            $license = $sentences->get($response->sentence->id)->license;
            $this->assertEquals($expectedLicense, $license);
        } else {
            $this->assertEmpty($response);
        }
    }

    public function testEditSentence_OK_angular() {
        $this->logInAs('contributor');
        $this->addHeader('Accept', 'application/json');

        $this->ajaxPost('/ja/sentences/edit_sentence', [
            'id' => '19', 'lang' => 'eng', 'text' => 'Where did I come from?',
        ]);

        $this->assertResponseOk();
        $actual = $this->_getBodyAsString();
        $expected = [
            '$' => new \PHPUnit\Framework\Constraint\Count(1),
            '$.result.id' => 19,
            '$.result.text' => 'Where did I come from?',
            '$.result.lang' => 'eng',
            '$.result.user.username' => 'contributor',
        ];
        $this->assertJsonDocumentMatches($actual, $expected);
    }

    public function testEditSentence_OK_nonAngular() {
        $this->logInAs('contributor');
        $this->ajaxPost('/ja/sentences/edit_sentence', [
            'id' => '19', 'lang' => 'eng', 'text' => 'Where did I come from?',
        ]);
        $this->assertResponseOk();
    }

    public function testEditSentence_doesntWorkForUnknownSentence() {
        $this->logInAs('contributor');
        $this->ajaxPost('/ja/sentences/edit_sentence', [
            'id' => '999999', 'lang' => 'epo', 'text' => 'Forlasu!',
        ]);
        $this->assertRedirect('/ja/home');
    }

    public function testEditLicense_returnsHTTP400IfNoId() {
        $this->logInAs('contributor');
        $this->post('/ja/sentences/edit_license', [
            'license' => 'CC0 1.0',
        ]);
        $this->assertResponseCode(400);
    }

    public function testEditLicense_returnsHTTP400IfNoLicense() {
        $this->logInAs('contributor');
        $this->post('/ja/sentences/edit_license', [
            'id' => 48,
        ]);
        $this->assertResponseCode(400);
    }

    public static function editLicenseProvider() {
        return [
            'can edit as user with permissions' =>
            [48, 'CC0 1.0', 'contributor', 'assertNotEquals'],
            'cannot edit as user without permissions' =>
            [54, 'CC0 1.0', 'kazuki', 'assertEquals'],
            'cannot switch to "admin_only" license as user' =>
            [48, '', 'contributor', 'assertEquals'],
            'cannot switch from "Licensing issue" as user' =>
            [52, 'CC BY 2.0 FR', 'advanced_contributor', 'assertEquals'],
        ];
    }

    /**
     * @dataProvider editLicenseProvider
     */
    public function testEditLicense_severalScenarios($sentenceId, $license, $username, $assertMethod) {
        $sentences = $this->fetchTable('Sentences');
        $oldSentence = $sentences->get($sentenceId);
        $this->logInAs($username);
        $this->post('/ja/sentences/edit_license', [
            'id' => $sentenceId,
            'license' => $license,
        ]);
        $newSentence = $sentences->get($sentenceId);
        $this->$assertMethod($oldSentence->license, $newSentence->license);
    }

    public function testSaveTranslation_asGuest() {
        $this->ajaxPost('/ja/sentences/save_translation', [
            'id' => '26',
            'selectLang' => 'fra',
            'value' => 'Elle essaie toujours de faire ce qu\'elle pense.'
        ]);
        $this->assertResponseError();
    }

    public function testSaveTranslation_asMember_nonAngular() {
        $this->logInAs('contributor');
        $this->ajaxPost('/ja/sentences/save_translation', [
            'id' => '26',
            'selectLang' => 'fra',
            'value' => 'Elle essaie toujours de faire ce qu\'elle pense.'
        ]);
        $this->assertResponseOk();
    }

    public function testSaveTranslation_asMember_angular() {
        $this->addHeader('Accept', 'application/json');
        $this->logInAs('contributor');

        $this->ajaxPost('/ja/sentences/save_translation', [
            'id' => '26',
            'selectLang' => 'fra',
            'value' => 'Elle essaie toujours de faire ce qu\'elle pense.'
        ]);

        $this->assertResponseOk();
        $actual = $this->_getBodyAsString();
        $expected = [
            '$' => new \PHPUnit\Framework\Constraint\Count(2),
            '$.translation.text' => 'Elle essaie toujours de faire ce qu\'elle pense.',
            '$.translation.lang' => 'fra',
            '$.translation.user_id' => 4,
            '$.translation.based_on_id' => 26,
            '$.sentence.id' => 26,
            '$.sentence.text' => 'Ella siempre intenta hacer lo que piensa.',
            '$.sentence.lang' => 'spa',
            '$.sentence.extraTranslationsCount' => -4,
            '$.sentence.expandLabel' => null,
        ];
        $this->assertJsonDocumentMatches($actual, $expected);
    }

    public function testSaveTranslation_sentenceWithLicensingIssue() {
        $this->logInAs('contributor');
        $this->ajaxPost('/en/sentences/save_translation', [
            'id' => '52',
            'selectLang' => 'rus',
            'value' => 'translation text',
        ]);
        $this->assertResponseEmpty();
    }

    public function testChangeLanguage_asGuest() {
        $this->ajaxPost('/ja/sentences/change_language', [
            'id' => '9',
            'newLang' => 'eng',
        ]);
        $this->assertResponseError();
    }

    public function testChangeLanguage_asMember() {
        $this->logInAs('contributor');
        $this->ajaxPost('/ja/sentences/change_language', [
            'id' => '9',
            'newLang' => 'eng',
        ]);
        $this->assertResponseOk();
    }

    public function testEditCorrectness_asGuest() {
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->post('/ja/sentences/edit_correctness', ['id' => '1', 'correctness' => '-1']);
        $this->assertRedirect('/ja/users/login');
    }

    public function testEditCorrectness_asContributor() {
        $this->logInAs('contributor');
        $this->post('/ja/sentences/edit_correctness', ['id' => '1', 'correctness' => '-1']);
        $this->assertRedirect('/');
    }

    public function testEditCorrectness_asAdvancedContributor() {
        $this->logInAs('advanced_contributor');
        $this->post('/ja/sentences/edit_correctness', ['id' => '1', 'correctness' => '-1']);
        $this->assertRedirect('/');
    }

    public function testEditCorrectness_asCorpusMaintainer() {
        $this->logInAs('corpus_maintainer');
        $this->post('/ja/sentences/edit_correctness', ['id' => '1', 'correctness' => '-1']);
        $this->assertRedirect('/');
    }

    public function testEditCorrectness_asAdmin() {
        $this->logInAs('admin');
        $this->post('/ja/sentences/edit_correctness', ['id' => '1', 'correctness' => '-1']);
        $this->assertRedirect('/ja/sentences/show/1');
    }

    public function testMarkUnreliable_asGuest() {
        $this->assertAccessUrlAs('/en/sentences/mark_unreliable/spammer', null, '');
    }

    public function testMarkUnreliable_asContributor() {
        $this->assertAccessUrlAs('/en/sentences/mark_unreliable/spammer', 'contributor', '/');
    }

    public function testMarkUnreliable_asAdvancedContributor() {
        $this->assertAccessUrlAs('/en/sentences/mark_unreliable/spammer', 'advanced_contributor', '/');
    }

    public function testMarkUnreliable_asCorpusMaintainer() {
        $this->assertAccessUrlAs('/en/sentences/mark_unreliable/spammer', 'corpus_maintainer', '/');
    }

    public function testMarkUnreliable() {
        $this->assertAccessUrlAs('/en/sentences/mark_unreliable/spammer', 'admin', '/en/sentences/of_user/spammer');
    }

    public static function searchAccessesProvider() {
        return [
            // url; user; is accessible or redirection url
            [ '/en/sentences/search', null, true ],
            [ '/en/sentences/search', 'contributor', true ],
            [ '/en/sentences/search?query=hacer&from=spa&to=fra', null, true ],
            [ '/en/sentences/search?query=hacer&from=spa&to=fra&sort=random', null, 302 ],
        ];
    }

    /**
     * @dataProvider searchAccessesProvider
     */
    public function testSearch($url, $user, $response) {
        $this->enableMockedSearch([1,2,3], 3, false);
        $this->assertAccessUrlAs($url, $user, $response);
    }

    public function testSearchError() {
        $this->enableMockedSearchError();
        $this->assertAccessUrlAs('/en/sentences/search?query=hacer&from=spa&to=fra', null, true);
        $this->assertResponseContains('An error occurred while performing the search');
    }

    public function testSearchQueryTimeExceeded() {
        $this->enableMockedQueryTimeExceededSearch();
        $this->assertAccessUrlAs('/en/sentences/search?query=hacer&from=spa&to=fra', null, true);
        $this->assertResponseContains('An error occurred while performing the search');
    }

    public function testSearchOutOfBoundsError() {
        $this->enableMockedSearchError('searchd error: offset out of bounds (offset=99990, max_matches=1000');
        $this->assertAccessUrlAs('/en/sentences/search?query=hacer&from=spa&to=fra&page=10000', null, 404);
    }

    public function testRandomSentence() {
        $this->enableMockedSearch([3], 1, false);
        $this->assertAccessUrlAs('/en/sentences/show/fra', null, '/en/sentences/show/3');
    }

    public function testRandomSentenceError() {
        $this->enableMockedSearchError();
        $this->assertAccessUrlAs('/en/sentences/show/fra', null, true);
        $this->assertResponseContains('An error occurred while fetching random sentences');
    }

    public function testPaginateRedirectsPageOutOfBoundsToLastPage_asGuest() {
        $user = 'kazuki';
        $userId = 7;
        $defaultNbPerPage = User::$defaultSettings['sentences_per_page'];

        $nbSentences = $this->addSentencesOfUser($userId, $defaultNbPerPage + 1);

        $lastPage = ceil($nbSentences / $defaultNbPerPage);

        $this->get("/en/sentences/of_user/$user?page=9999999");
        $this->assertRedirect("/en/sentences/of_user/$user?page=$lastPage");
    }

    public function testPaginateRedirectsPageOutOfBoundsToLastPage_withUserSetting() {
        $user = 'kazuki';
        $userId = 7;
        $users = $this->fetchTable('Users');
        $nbPerPageSetting = $users->getSettings($userId)['settings']['sentences_per_page'];

        $nbSentences = $this->addSentencesOfUser($userId, $nbPerPageSetting + 1);

        $lastPage = ceil($nbSentences / $nbPerPageSetting);

        $this->logInAs($user);
        $this->get("/en/sentences/of_user/$user?page=9999999");
        $this->assertRedirect("/en/sentences/of_user/$user?page=$lastPage");
    }

    public function testPaginateRedirectsPageOutOfBoundsToLastPage_search() {
        $defaultNbPerPage = User::$defaultSettings['sentences_per_page'];
        $nbSentences = 42;
        $this->enableMockedSearch([1,2,3], $nbSentences, false);

        $lastPage = ceil($nbSentences / $defaultNbPerPage);

        $this->get("/en/sentences/search?q=hello&page=9999999");
        $this->assertRedirect("/en/sentences/search?q=hello&page=$lastPage");
    }
}
