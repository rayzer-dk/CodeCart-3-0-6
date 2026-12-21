<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Pagination class
*/
class Pagination {
	public $total = 0;
	public $page = 1;
	public $limit = 20;
	public $num_links = 8;
	public $url = '';
	public $text = '';
	public $text_first = '|&lt;';
	public $text_last = '&gt;|';
	public $text_next = '&gt;';
	public $text_prev = '&lt;';

	/**
     * 
     *
     * @return	text
     */
	public function render() {
		$total = $this->total;

		if ($this->page < 1) {
			$page = 1;
		} else {
			$page = (int)$this->page;
		}

		if (!(int)$this->limit) {
			$limit = 10;
		} else {
			$limit = $this->limit;
		}

		$num_links = $this->num_links;
		$num_pages = (int)ceil($total / $limit);
		// Keep all desktop links intact; mark a compact, three-number mobile window.
		$mobile_start = max(1, min($page - 1, $num_pages - 2));
		$mobile_end = min($num_pages, $mobile_start + 2);

		$this->url = str_replace('%7Bpage%7D', '{page}', $this->url);

		$output = '<ul class="pagination ccp-pagination">';

		if ($page > 1) {
			$output .= '<li class="ccp-page-edge ccp-page-first' . ($mobile_start === 1 ? ' ccp-page-extra' : '') . '"><a href="' . $this->pageUrl(1) . '">' . $this->text_first . '</a></li>';
			
			$output .= '<li class="ccp-page-edge ccp-page-prev"><a href="' . $this->pageUrl($page - 1) . '">' . $this->text_prev . '</a></li>';
		}

		if ($num_pages > 1) {
			if ($num_pages <= $num_links) {
				$start = 1;
				$end = $num_pages;
			} else {
				$start = $page - floor($num_links / 2);
				$end = $page + floor($num_links / 2);

				if ($start < 1) {
					$end += abs($start) + 1;
					$start = 1;
				}

				if ($end > $num_pages) {
					$start -= ($end - $num_pages);
					$end = $num_pages;
				}
			}

			for ($i = (int)$start; $i <= $end; $i++) {
				$mobile_class = ($i < $mobile_start || $i > $mobile_end) ? ' ccp-page-extra' : '';
				if ($page == $i) {
					$output .= '<li class="active ccp-page-number"><span aria-current="page">' . $i . '</span></li>';
				} else {
					$output .= '<li class="ccp-page-number' . $mobile_class . '"><a href="' . $this->pageUrl($i) . '">' . $i . '</a></li>';
				}
			}
		}

		if ($page < $num_pages) {
			$output .= '<li class="ccp-page-edge ccp-page-next"><a href="' . $this->pageUrl($page + 1) . '">' . $this->text_next . '</a></li>';
			$output .= '<li class="ccp-page-edge ccp-page-last' . ($mobile_end === $num_pages ? ' ccp-page-extra' : '') . '"><a href="' . $this->pageUrl($num_pages) . '">' . $this->text_last . '</a></li>';
		}

		$output .= '</ul>';

		if ($num_pages > 1) {
			return $output;
		} else {
			return '';
		}
	}

	private function pageUrl(int $page): string {
		if ($page !== 1) {
			return str_replace('{page}', (string)$page, $this->url);
		}
		// If the placeholder was the first query parameter, retain '?' for
		// following filters/sort values rather than leaving a bare ampersand.
		$url = str_replace(array('?page={page}&amp;', '?page={page}&'), '?', $this->url);
		return str_replace(array('&amp;page={page}', '?page={page}', '&page={page}'), '', $url);
	}
}
