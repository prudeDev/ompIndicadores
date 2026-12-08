<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresBooks.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresBooks
 * @ingroup plugins_generic_indicadores
 *
 * @brief What the indicators need of a book: identifiers, chapters and
 *        formats, and its usage turned into COUNTER items.
 */

import('classes.core.Services');
import('plugins.generic.indicadores.classes.IndicadoresStats');

class IndicadoresBooks {

	/** ONIX codes that hold an ISBN: 15 ISBN-13, 02 ISBN-10. */
	const ISBN_CODES = array('15', '02');

	/**
	 * Published books of a press.
	 *
	 * @return array [submissions, total]
	 */
	public static function published($contextId, $count = null, $offset = 0, $searchPhrase = null) {
		$args = array('contextId' => (int) $contextId, 'status' => STATUS_PUBLISHED, 'orderBy' => 'datePublished', 'orderDirection' => 'DESC');
		if ($searchPhrase) $args['searchPhrase'] = $searchPhrase;
		$total = Services::get('submission')->getMax($args);
		if ($count) {
			$args['count'] = (int) $count;
			$args['offset'] = (int) $offset;
		}
		$submissions = iterator_to_array(Services::get('submission')->getMany($args), false);
		return array($submissions, $total);
	}

	/**
	 * Identifiers, chapters and formats of a book.
	 */
	public static function describe($submission, $request) {
		$publication = $submission->getCurrentPublication();
		$isbn = null;
		$formats = array();
		foreach ((array) $publication->getData('publicationFormats') as $format) {
			$codes = $format->getIdentificationCodes();
			while ($code = $codes->next()) {
				if (!$isbn && in_array($code->getCode(), self::ISBN_CODES, true)) {
					$isbn = self::isbn($code->getValue());
				}
			}
			$formats[] = array(
				'formatId' => (int) $format->getId(),
				'name' => $format->getLocalizedName(),
				'remoteUrl' => $format->getRemoteURL() ?: null,
			);
		}

		$chapters = array();
		$result = DAORegistry::getDAO('ChapterDAO')->getByPublicationId($publication->getId());
		while ($chapter = $result->next()) {
			$chapters[] = array(
				'chapterId' => (int) $chapter->getId(),
				'title' => $chapter->getLocalizedFullTitle(),
				'doi' => $chapter->getStoredPubId('doi') ?: null,
			);
		}

		$date = $publication->getData('datePublished');
		return array(
			'submissionId' => (int) $submission->getId(),
			'title' => $publication->getLocalizedFullTitle(),
			'doi' => $publication->getStoredPubId('doi') ?: null,
			'isbn' => $isbn,
			'datePublished' => $date ?: null,
			'yop' => $date ? substr($date, 0, 4) : null,
			'url' => $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'catalog', 'book', $submission->getBestId()),
			'chapters' => $chapters,
			'formats' => $formats,
		);
	}

	/**
	 * COUNTER items of every published book (TR) or chapter (IR).
	 */
	public static function counterItems($context, $reportId, $from, $to, $request) {
		list($submissions) = self::published($context->getId());
		$ids = array();
		foreach ($submissions as $submission) $ids[] = (int) $submission->getId();
		$usage = $ids ? IndicadoresStats::usage($context->getId(), $from, $to, $ids) : array();

		$items = array();
		foreach ($submissions as $submission) {
			$id = (int) $submission->getId();
			if (!isset($usage[$id])) continue;
			$book = self::describe($submission, $request);
			$u = $usage[$id];
			$bookItem = array(
				'title' => $book['title'],
				'doi' => $book['doi'],
				'isbn' => $book['isbn'],
				'proprietaryId' => $context->getPath() . ':' . $id,
				'uri' => $book['url'],
				'yop' => $book['yop'],
			);

			if ($reportId === 'TR') {
				$requests = self::sum($u['downloads'], $u['clicks']);
				$items[] = array_merge($bookItem, array(
					'investigations' => self::sum($u['views'], $requests),
					'requests' => $requests,
				));
				continue;
			}

			foreach ($book['chapters'] as $chapter) {
				$byMonth = isset($u['chapters'][$chapter['chapterId']]) ? $u['chapters'][$chapter['chapterId']] : array();
				$items[] = array(
					'title' => $chapter['title'],
					'doi' => $chapter['doi'],
					'proprietaryId' => $context->getPath() . ':' . $id . ':' . $chapter['chapterId'],
					'uri' => $book['url'],
					'yop' => $book['yop'],
					'investigations' => $byMonth,
					'requests' => $byMonth,
					'parent' => $bookItem,
				);
			}
		}
		return $items;
	}

	/**
	 * Header data of the COUNTER reports of a press.
	 */
	public static function counterHeader($context, $plugin) {
		return array(
			'institutionName' => $context->getLocalizedName(),
			'institutionId' => $context->getPath(),
			'platform' => $context->getLocalizedName(),
			'publisher' => $context->getData('publisherInstitution') ?: $context->getLocalizedName(),
			'createdBy' => $context->getLocalizedName(),
			'registryRecord' => $plugin->getSetting($context->getId(), 'registryRecord') ?: null,
		);
	}

	public static function sum($a, $b) {
		foreach ($b as $month => $n) {
			$a[$month] = (isset($a[$month]) ? $a[$month] : 0) + $n;
		}
		return $a;
	}

	/**
	 * The ISBN as OMP stores it, keeping the hyphens the press typed (the
	 * group boundaries cannot be rebuilt without the ISBN range table).
	 */
	protected static function isbn($value) {
		$value = trim((string) $value);
		return $value !== '' ? $value : null;
	}
}
