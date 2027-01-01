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
 */
namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Core\Configure;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\Validation\Validator;
use App\Model\CurrentUser;
use App\Model\Exception\InvalidValueException;
use App\Model\Search;
use App\Model\Search\LangFilter;
use App\Search\Exception\SearchQueryException;
use App\Search\Exception\OffsetOutOfBoundsException;
use App\Lib\LanguagesLib;

class VocabularyTable extends Table
{
    public function getSchema(): TableSchemaInterface
    {
        $schema = parent::getSchema();
        $schema->setColumnType('text', 'text');
        return $schema;
    }

    public function initialize(Array $config): void
    {
        $this->setTable('vocabulary');
        $this->setEntityClass('App\Model\Entity\Vocable');

        $this->hasMany('UsersVocabulary');
        $this->belongsTo('Sentences');

        $this->addBehavior('Timestamp');
        if (Configure::read('Search.enabled')) {
            $this->addBehavior('Sphinx', ['alias' => $this->getAlias()]);
        }
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->isUnique(['text', 'lang']));

        return $rules;
    }

    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->notEmptyString('text');

        $languages = array_keys(LanguagesLib::languagesInTatoeba());
        $validator
            ->allowEmptyString('lang')
            ->add('lang', [
                'inList' => [
                    'rule' => ['inList', $languages]
                ]
            ]);

        return $validator;
    }

    public function beforeSave(\Cake\Event\EventInterface $event, $entity, $options)
    {
        if ($entity->isNew() || $entity->isDirty('lang') || $entity->isDirty('text')) {
            $lang = $entity->lang;
            $text = $entity->text;
            $entity->numSentences = $this->_getNumberOfSentences($lang, $text);
        }
    }

    /**
     * Adds an item into the vocabulary list of current user.
     *
     * @param string $lang Language of the vocabulary item.
     * @param string $text Text of the vocabulary item.
     *
     * @return Cake\ORM\Entity|false
     */
    public function addItem($lang, $text)
    {
        $newVocable = $this->newEntity(compact('lang', 'text'));
        if ($newVocable->hasErrors()) {
            return false;
        }

        $vocable = $this->find()
                        ->where([
                            'text' => $newVocable->text,
                            'lang' => $newVocable->lang,
                        ])
                        ->first();

        if ($vocable) {
            $this->_updateNumSentences($vocable);
        } else {
            $vocable = $this->save($newVocable);
        }

        if ($vocable) {
            $alreadyAdded = $this->UsersVocabulary->findFirst(
                $vocable->id,
                CurrentUser::get('id')
            );
            if ($alreadyAdded) {
                $vocable->duplicate = true;
            } else {
                try {
                    $added = $this->UsersVocabulary->add(
                        $vocable->id,
                        CurrentUser::get('id')
                    );
                    if (!$added) {
                        $vocable->duplicate = true;
                    }
                } catch (\PDOException $e) {
                    $vocable->duplicate = true;
                }
            }

            if (Configure::read('Search.enabled')) {
                $vocable->query = Search::exactSearchQuery($vocable->text);
            }
        }

        return $vocable;
    }

    /**
     * Returns the number of sentences for $text in language $lang.
     *
     * This uses the search engine (Sphinx) to count the number of search result
     * for an exact search on $text in language $lang.
     *
     * @param $lang string Language of the vocabulary item
     * @param $text string Text of the vocabulary item.
     *
     * @return int
     */
    private function _getNumberOfSentences($lang, $text)
    {
        if (!Configure::read('Search.enabled')) {
            return null;
        }
        $search = new Search();
        try {
            $search->setFilter((new LangFilter())->anyOf([$lang]));
        } catch (InvalidValueException $e) {
            return null;
        }
        $search->filterByQuery(Search::exactSearchQuery($text));

        $query = $this->Sentences->find('withSphinx', [
            'sphinx' => $search->asSphinx()
        ]);
        try {
            return $query->count();
        } catch (SearchQueryException|OffsetOutOfBoundsException $e) {
            return null;
        }
    }

    /**
     * Finder used to paginate all the vocabulary
     * items in language $options['lang'] for which sentences are needed.
     * We assume that a vocabulary item needs sentences if there are less than
     * 10 sentences for it.
     * The vocabulary items are sorted be number of sentences.
     *
     * @param $options['lang'] string
     */
    public function findPaginated(SelectQuery $query, array $options)
    {
        $query
            ->select(['id', 'lang', 'text', 'numSentences', 'numAdded'])
            ->where([
                'numSentences <' => 10,
                'numAdded >' => 0
            ]);
        $lang = $options['lang'];
        if (!empty($lang)) {
            $query->where(['lang' => $lang]);
        }

        return $query;
    }

    /**
     * Finder to get paginated vocabulary for user.
     *
     * @param  int    $options['userId'] ID for user.
     * @param  string $options['lang']   Language.
     */
    public function findPaginatedUser(SelectQuery $query, array $options)
    {
        $query
            ->select(['id', 'lang', 'text', 'numSentences', 'numAdded'])
            ->innerJoinWith(
                'UsersVocabulary',
                fn($q) => $q->where(['user_id' => $options['userId']])
            );

        $lang = $options['lang'];
        if (!empty($lang)) {
            $query->where(['lang' => $lang]);
        }

        return $query;
    }

    /**
     * Increment vocabulary numSentences value by one if sentence contains
     * vocabulary.
     *
     * @param  int    $id       Vocabulary item id.
     * @param  string $sentence Sentence which should contain vocabulary text.
     *
     * @return int              Vocaubualry numSentences value.
     */
    public function incrementNumSentences($id, $sentence)
    {
        $vocabulary = $this->get($id);

        if ($this->_sentenceContainsText($sentence, $vocabulary->text)) {
            $vocabulary->numSentences++;
            $result = $this->save($vocabulary);
        } else {
            $result = $vocabulary;
        }

        return $result->numSentences;
    }

    /**
     * Return true if sentence contains given text.
     *
     * @param  string $sentence Haystack to be searched.
     * @param  string $text     Needle to be searched for.
     *
     * @return boolean
     */
    private function _sentenceContainsText($sentence, $text)
    {
        return mb_stripos($sentence, $text) !== false;
    }

    /**
     * Sync the numSentences column on vocabulary items with the Sphinx index.
     */
    public function findSyncNumSentences(SelectQuery $query): SelectQuery
    {
        return $query->formatResults(fn($results) => $results->map(function ($item) {
            $numSentences = $this->_updateNumSentences($item);
            $item->numSentences = $numSentences;
            return $item;
        }));
    }

    public function findWithCanEditPermission(SelectQuery $query): SelectQuery
    {
        return $query->formatResults(fn($results) => $results->map(function ($item) {
            if ($item instanceof \App\Model\Entity\Vocable) {
                $canEdit = CurrentUser::isModerator();
                $vocabulary = $item;
            } else {
                $vocabulary = $item->vocabulary;
                $canEdit = CurrentUser::isModerator() ||
                           ($vocabulary->has('numAdded') && $vocabulary->numAdded <= 1 &&
                            $item->has('user_id') && $item->user_id == CurrentUser::get('id'));
            }
            $vocabulary->canEdit = $canEdit;
            return $item;
        }));
    }

    /**
     * Updates the number of sentences for a vocabulary item.
     *
     * @param array $vocabulary Vocabulary item.
     *
     * @return $int Number of sentences in Sphinx index.
     */
    private function _updateNumSentences($vocabulary)
    {
        $numSentences = $vocabulary['numSentences'];

        $indexedNumSentences = $this->_getNumberOfSentences(
            $vocabulary['lang'],
            $vocabulary['text']
        );

        if (is_null($indexedNumSentences)) {
            return $numSentences;
        } else {
            if ($numSentences !== $indexedNumSentences) {
                $data = $this->get($vocabulary['id']);
                $data->numSentences = $indexedNumSentences;
                $this->save($data);
            }
            return $indexedNumSentences;
        }
    }
}
