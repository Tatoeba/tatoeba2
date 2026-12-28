<?php
namespace App\Test\TestCase\Controller;

use App\Controller\ActivitiesController;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use App\Test\TestCase\Controller\TatoebaControllerTestTrait;

class ActivitiesControllerTest extends TestCase {
    use IntegrationTestTrait;
    use TatoebaControllerTestTrait;

    public array $fixtures = array(
        'app.Audios',
        'app.FavoritesUsers',
        'app.Links',
        'app.PrivateMessages',
        'app.Sentences',
        'app.SentencesLists',
        'app.SentencesSentencesLists',
        'app.Transcriptions',
        'app.Users',
        'app.UsersLanguages',
        'app.UsersSentences',
        'app.WikiArticles',
    );

    public static function accessesProvider() {
        return [
            // url; user; is accessible or redirection url
            [ '/en/activities/adopt_sentences', null, '/en/users/login?redirect=%2Fen%2Factivities%2Fadopt_sentences' ],
            [ '/en/activities/adopt_sentences', 'contributor', true ],
            [ '/en/activities/adopt_sentences/jav', null, '/en/users/login?redirect=%2Fen%2Factivities%2Fadopt_sentences%2Fjav' ],
            [ '/en/activities/adopt_sentences/jav', 'contributor', true ],
            [ '/en/activities/translate_sentences', null, '/en/users/login?redirect=%2Fen%2Factivities%2Ftranslate_sentences' ],
            [ '/en/activities/translate_sentences', 'contributor', true ],
            [ '/en/activities/translate_sentences?langFrom=fra',                              'contributor', '/en/sentences/search?from=fra&sort=random' ],
            [ '/en/activities/translate_sentences?langFrom=fra&excludeLangTo=yes',            'contributor', '/en/sentences/search?from=fra&sort=random' ],
            [ '/en/activities/translate_sentences?langFrom=fra&langTo=spa',                   'contributor', '/en/sentences/search?from=fra&sort=random' ],
            [ '/en/activities/translate_sentences?langFrom=fra&excludeLangTo=yes&langTo=spa', 'contributor', '/en/sentences/search?from=fra&sort=random&trans_filter=exclude&trans_to=spa' ],
            [ '/en/activities/translate_sentences_of/admin', null, true ],
            [ '/en/activities/translate_sentences_of/admin', 'contributor', true ],
            [ '/en/activities/translate_sentences_of/admin/fra', null, true ],
            [ '/en/activities/translate_sentences_of/admin/fra', 'contributor', true ],
            [ '/en/activities/translate_sentences_of/invalid', null, '/en/users/all' ],
        ];
    }

    /**
     * @dataProvider accessesProvider
     */
    public function testActivitiesControllerAccess($url, $user, $response) {
        $this->assertAccessUrlAs($url, $user, $response);
    }

    public function testPaginateRedirectsPageOutOfBoundsToLastPage() {
        $user = 'kazuki';
        $userId = 7;
        $lastPage = 3;

        $this->get("/en/activities/translate_sentences_of/$user?page=9999999");

        $this->assertRedirect("/en/activities/translate_sentences_of/$user?page=$lastPage");
    }
}
