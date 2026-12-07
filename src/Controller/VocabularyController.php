<?php
/**
 * Tatoeba Project, free collaborative creation of multilingual corpuses project
 * Copyright (C) 2016  HO Ngoc Phuong Trang <tranglich@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * PHP version 5
 *
 * @category PHP
 * @package  Tatoeba
 * @author   HO Ngoc Phuong Trang <tranglich@gmail.com>
 * @license  Affero General Public License
 * @link     https://tatoeba.org
 */
namespace App\Controller;

use App\Controller\AppController;
use Cake\Event\Event;
use App\Model\CurrentUser;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Routing\Router;

/**
 * Controller for vocabulary.
 *
 * @category Vocabulary
 * @package  Controllers
 * @author   HO Ngoc Phuong Trang <tranglich@gmail.com>
 * @license  Affero General Public License
 * @link     https://tatoeba.org
 */
class VocabularyController extends AppController
{
    public $paginate = [
        'limit' => 50,
    ];

    /**
     * Before filter.
     *
     * @return void
     */
    public function beforeFilter(\Cake\Event\EventInterface $event)
    {
        $this->Security->setConfig('unlockedActions', [
            'save', 'save_sentence', 'edit'
        ]);
        return parent::beforeFilter($event);
    }


    /**
     * Page that lists all the vocabulary items of given user in given language.
     *
     * @param $username string Username of the user.
     * @param $lang     string Language of the items.
     */
    public function of($username, $lang = null)
    {
        $userId = $this->fetchTable('Users')->getIdFromUsername($username);

        if (!$userId) {
            $this->Flash->set(format(
                __('No user with this username: {username}'),
                array('username' => $username)
            ));
            return $this->redirect(
                array('controller'=>'users',
                  'action' => 'all')
            );
        }
        $query = $this->fetchTable('UsersVocabulary')
            ->find('paginated', compact('userId', 'lang'));
        $settings = [
            'order' => ['created' => 'DESC']
        ];
        $results = $this->paginate($query, $settings);

        $vocabulary = $this->Vocabulary->syncNumSentences($results);
        $vocabulary = $this->Vocabulary->addCanEditPermission($vocabulary);

        $this->set('vocabulary', $vocabulary);
        $this->set('username', $username);
        $this->set('canDelete', $username == CurrentUser::get('username'));
    }


    /**
     * Page where users can add new vocabulary items to their list.
     */
    public function add()
    {
    }

    public function edit($id)
    {
        $this->autoRender = false;

        $usersVocab = $this->fetchTable('UsersVocabulary')
            ->find()
            ->where(['vocabulary_id' => (int)$id])
            ->contain('Vocabulary')
            ->all();

        if ($usersVocab->count() == 0) {
            return $this->response->withStatus(404);
        }

        $canEdit = CurrentUser::isModerator() ||
                   ($usersVocab->count() == 1 && $usersVocab->first()->user_id == CurrentUser::get('id'));
        if (!$canEdit) {
            return $this->response->withStatus(403);
        }

        $vocab = $usersVocab->first()->vocabulary;
        $this->Vocabulary->patchEntity(
            $vocab,
            $this->request->getData(),
            ['fields' => ['lang', 'text']]
        );

        if (!$this->Vocabulary->save($vocab)) {
            $errors = $vocab->getErrors();

            if (isset($errors['text']['_isUnique'])) {
                $errors['text']['_isUnique'] = format(
                    __('The vocabulary item \'{vocabText}\' already exists for this language.'),
                    ['vocabText' => h($vocab->text)]
                );
            }

            foreach ($errors as $error) {
                foreach ($error as $id => $message) {
                    $this->Flash->set($message);
                }
            }

            return $this->response->withStatus(400);
        }
    }

    /**
     * Page that lists all the vocabulary items for which sentences are wanted.
     *
     * @param $lang string Language of the vocabulary items.
     */
    public function add_sentences($lang = null)
    {   
        $this->request->getSession()->write('vocabulary_requests_filtered_lang', $lang);

        $query = $this->Vocabulary->find('paginated', compact('lang'));
        $settings = [
            'order' => ['numSentences' => 'ASC'],
        ];
        $vocabulary = $this->paginate($query, $settings);

        $vocabulary = $this->Vocabulary->addCanEditPermission($vocabulary);

        $this->set('vocabulary', $vocabulary);
        $this->set('langFilter', $lang);
    }


    /**
     * Save a vocabulary item.
     */
    public function save()
    {
        $lang = $this->request->getData('lang');
        $text = $this->request->getData('text');

        $result = $this->Vocabulary->addItem($lang, $text);

        $this->set('result', $result);
        $this->viewBuilder()
            ->setClassName('Json')
            ->setOption('serialize', 'result');
    }


    /**
     * Removes vocabulary item of given id.
     *
     * @param $vocabularyId int Vocabulary item id.
     */
    public function remove($vocabularyId)
    {
        $UsersVocabulary = $this->fetchTable('UsersVocabulary');
        $data = $UsersVocabulary->findFirst(
            $vocabularyId,
            CurrentUser::get('id')
        );

        if ($data) {
            $UsersVocabulary->delete($data);
        }

        $this->set('vocabularyId', array('id' => $vocabularyId, 'data' => $data));
        $this->viewBuilder()
            ->setClassName('Json')
            ->setOption('serialize', 'vocabularyId');
    }


    /**
     * Saves a sentence for vocabulary of given id and updates the count of
     * sentences for that vocabulary item.
     *
     * @param int $vocabularyId Hexadecimal value of the vocabulary id.
     */
    public function save_sentence($vocabularyId)
    {
        $sentenceLang = $this->request->getData('lang');
        $sentenceText = $this->request->getData('text');
        $userId = CurrentUser::get('id');
        $username = CurrentUser::get('username');

        $this->loadComponent('CommonSentence');
        $savedSentence = $this->CommonSentence->addNewSentence(
            $sentenceLang,
            $sentenceText,
            $userId,
            $username
        );

        if (!$savedSentence->isDuplicate) {
            $numSentences = $this->Vocabulary->incrementNumSentences(
                $vocabularyId,
                $sentenceText
            );
        }

        $sentence = [
            'id' => $savedSentence->id,
            'text' => $sentenceText,
            'duplicate' => $savedSentence->isDuplicate,
            'url' => Router::url([
                'controller' => 'sentences',
                'action' => 'show',
                $savedSentence->id,
            ]),
        ];

        $this->set('sentence', $sentence);
        $this->viewBuilder()
            ->setClassName('Json')
            ->setOption('serialize', 'sentence');
    }
}
