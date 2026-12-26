(function () {
	'use strict';

	if (typeof window.clariwayFront === 'undefined' || typeof window.axe === 'undefined') {
		return;
	}

	const cfg = window.clariwayFront;
	let drawerEl = null;
	let closeBtnEl = null;
	let saveBtnEl = null;
	let triggerEl = null;
	let highlightedEl = null;
	let lastFindings = null;

	function clearHighlight() {
		if (highlightedEl) {
			highlightedEl.classList.remove('clariway-highlight-outline');
			highlightedEl = null;
		}
	}

	function closeDrawer() {
		if (!drawerEl) {
			return;
		}
		clearHighlight();
		drawerEl.hidden = true;
		if (triggerEl && typeof triggerEl.focus === 'function') {
			triggerEl.focus();
		}
	}

	function serializeAxeFindings(results) {
		const out = [];
		const pushList = function (list, type) {
			(list || []).forEach(function (rule) {
				(rule.nodes || []).forEach(function (node) {
					out.push({
						finding_type: type,
						rule_id: rule.id || '',
						impact: node.impact || rule.impact || 'moderate',
						wcag_tags: Array.isArray(rule.tags) ? rule.tags.filter(function (t) { return t.indexOf('wcag') === 0 || t.indexOf('best-practice') === 0; }).join(', ') : '',
						help_text: rule.help || '',
						help_url: rule.helpUrl || '',
						selector: Array.isArray(node.target) ? String(node.target[0] || '') : '',
						html_snippet: node.html || '',
						failure_summary: node.failureSummary || '',
					});
				});
			});
		};
		pushList(results.violations, 'violation');
		pushList(results.incomplete, 'incomplete');
		return out;
	}

	async function saveCurrentAudit() {
		if (!cfg.restUrl || !cfg.nonce || !Array.isArray(lastFindings) || !drawerEl) {
			return;
		}
		const body = drawerEl.querySelector('.clariway-drawer__body');
		let statusEl = drawerEl.querySelector('.clariway-drawer__save-status');
		if (!statusEl) {
			statusEl = document.createElement('div');
			statusEl.className = 'clariway-drawer__save-status clariway-drawer__notice';
			body.insertBefore(statusEl, body.firstChild);
		}
		if (saveBtnEl) {
			saveBtnEl.disabled = true;
			saveBtnEl.textContent = cfg.i18n.saving || 'Saving…';
		}

		try {
			const headers = {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce,
			};
			const createRes = await fetch(cfg.restUrl + 'scans', {
				method: 'POST',
				headers: headers,
				body: JSON.stringify({
					wcag_level: 'wcag22aa',
					viewport: window.innerWidth <= 480 ? 'mobile' : 'desktop',
					total_pages: 1,
				}),
			});
			if (!createRes.ok) {
				throw new Error('HTTP ' + createRes.status);
			}
			const created = await createRes.json();
			const scanId = created.scan_id;

			const pageRes = await fetch(cfg.restUrl + 'scans/' + encodeURIComponent(scanId) + '/page', {
				method: 'POST',
				headers: headers,
				body: JSON.stringify({
					post_id: cfg.postId || 0,
					page_title: document.title || window.location.pathname,
					page_url: window.location.href,
					findings: lastFindings,
				}),
			});
			if (!pageRes.ok) {
				throw new Error('HTTP ' + pageRes.status);
			}

			await fetch(cfg.restUrl + 'scans/' + encodeURIComponent(scanId) + '/finish', {
				method: 'POST',
				headers: headers,
				body: JSON.stringify({ status: 'completed' }),
			});

			while (statusEl.firstChild) {
				statusEl.removeChild(statusEl.firstChild);
			}
			statusEl.appendChild(document.createTextNode((cfg.i18n.saved || 'Saved to Findings Explorer.') + ' '));
			if (cfg.findingsUrl) {
				const link = document.createElement('a');
				link.href = cfg.findingsUrl + '&scan_id=' + encodeURIComponent(scanId);
				link.target = '_blank';
				link.rel = 'noopener noreferrer';
				link.textContent = cfg.i18n.viewReport || 'Open report ↗';
				statusEl.appendChild(link);
			}
		} catch (err) {
			statusEl.textContent = (cfg.i18n.saveError || 'Could not save scan results.') + ' (' + err.message + ')';
		} finally {
			if (saveBtnEl) {
				saveBtnEl.disabled = false;
				saveBtnEl.textContent = cfg.i18n.saveReport || 'Save to report';
			}
		}
	}

	function ensureDrawer() {
		if (drawerEl) {
			return drawerEl;
		}
		drawerEl = document.createElement('aside');
		drawerEl.id = 'clariway-drawer';
		drawerEl.setAttribute('role', 'dialog');
		drawerEl.setAttribute('aria-label', cfg.i18n.title);
		drawerEl.hidden = true;

		const header = document.createElement('div');
		header.className = 'clariway-drawer__header';

		const h2 = document.createElement('h2');
		h2.textContent = cfg.i18n.title;

		const actions = document.createElement('div');
		actions.className = 'clariway-drawer__actions';

		if (cfg.restUrl && cfg.nonce) {
			saveBtnEl = document.createElement('button');
			saveBtnEl.type = 'button';
			saveBtnEl.className = 'clariway-drawer__btn';
			saveBtnEl.textContent = cfg.i18n.saveReport || 'Save to report';
			saveBtnEl.disabled = true;
			saveBtnEl.addEventListener('click', saveCurrentAudit);
			actions.appendChild(saveBtnEl);
		}

		const rerunBtn = document.createElement('button');
		rerunBtn.type = 'button';
		rerunBtn.className = 'clariway-drawer__btn';
		rerunBtn.textContent = cfg.i18n.rerun;
		rerunBtn.addEventListener('click', runAudit);

		closeBtnEl = document.createElement('button');
		closeBtnEl.type = 'button';
		closeBtnEl.className = 'clariway-drawer__btn clariway-drawer__btn--close';
		closeBtnEl.textContent = cfg.i18n.close;
		closeBtnEl.addEventListener('click', closeDrawer);

		actions.appendChild(rerunBtn);
		actions.appendChild(closeBtnEl);
		header.appendChild(h2);
		header.appendChild(actions);

		const body = document.createElement('div');
		body.className = 'clariway-drawer__body';

		drawerEl.appendChild(header);
		drawerEl.appendChild(body);
		document.body.appendChild(drawerEl);

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && drawerEl && !drawerEl.hidden) {
				closeDrawer();
			}
		});

		return drawerEl;
	}

	function highlightSelector(selector) {
		clearHighlight();
		try {
			const el = document.querySelector(selector);
			if (el) {
				highlightedEl = el;
				el.classList.add('clariway-highlight-outline');
				el.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
		} catch (e) {
			// Ignore complex shadow/iframe selectors.
		}
	}

	function renderRuleNodeCard(rule, node) {
		const card = document.createElement('div');
		card.className = 'clariway-drawer__item';

		const impact = node.impact || rule.impact || 'moderate';
		const badge = document.createElement('span');
		badge.className = 'clariway-drawer__impact clariway-drawer__impact--' + impact;
		badge.textContent = impact.toUpperCase();

		const title = document.createElement('strong');
		title.textContent = rule.help;

		card.appendChild(badge);
		card.appendChild(title);

		if (node.failureSummary) {
			const summaryEl = document.createElement('p');
			summaryEl.className = 'clariway-drawer__summary';
			summaryEl.textContent = node.failureSummary;
			card.appendChild(summaryEl);
		}

		const selector = Array.isArray(node.target) ? node.target[0] : '';
		if (selector) {
			const selCode = document.createElement('div');
			selCode.className = 'clariway-drawer__selector';
			selCode.textContent = selector;
			card.appendChild(selCode);
		}

		const cardActions = document.createElement('div');
		cardActions.className = 'clariway-drawer__card-actions';

		if (selector) {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'clariway-drawer__btn';
			btn.textContent = cfg.i18n.highlight;
			btn.addEventListener('click', function () {
				highlightSelector(selector);
			});
			cardActions.appendChild(btn);
		}

		if (rule.helpUrl) {
			const guideLink = document.createElement('a');
			guideLink.href = rule.helpUrl;
			guideLink.target = '_blank';
			guideLink.rel = 'noopener noreferrer';
			guideLink.className = 'clariway-drawer__link';
			guideLink.textContent = cfg.i18n.guideLink || 'WCAG guide ↗';
			cardActions.appendChild(guideLink);
		}

		if (cardActions.firstChild) {
			card.appendChild(cardActions);
		}

		return card;
	}

	async function runAudit() {
		const drawer = ensureDrawer();
		const body = drawer.querySelector('.clariway-drawer__body');
		drawer.hidden = false;
		clearHighlight();
		lastFindings = null;
		if (saveBtnEl) {
			saveBtnEl.disabled = true;
		}
		body.textContent = cfg.i18n.running;
		if (closeBtnEl) {
			closeBtnEl.focus();
		}

		try {
			const results = await window.axe.run(
				{ exclude: [['#clariway-drawer'], ['#wpadminbar']] },
				{
					runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] },
					resultTypes: ['violations', 'incomplete'],
				}
			);

			lastFindings = serializeAxeFindings(results);
			if (saveBtnEl) {
				saveBtnEl.disabled = false;
			}

			while (body.firstChild) {
				body.removeChild(body.firstChild);
			}

			const notice = document.createElement('div');
			notice.className = 'clariway-drawer__notice';
			notice.textContent = cfg.i18n.honestNotice;
			body.appendChild(notice);

			const summary = document.createElement('p');
			const vCount = results.violations.reduce(function (acc, r) { return acc + r.nodes.length; }, 0);
			const iCount = results.incomplete.reduce(function (acc, r) { return acc + r.nodes.length; }, 0);

			const strongCount = document.createElement('strong');
			strongCount.textContent = cfg.i18n.violations + ': ' + vCount;
			summary.appendChild(strongCount);
			summary.appendChild(document.createTextNode(' · ' + cfg.i18n.needsReview + ': ' + iCount));
			body.appendChild(summary);

			if (!results.violations.length) {
				const ok = document.createElement('p');
				ok.textContent = cfg.i18n.noIssues;
				body.appendChild(ok);
			} else {
				results.violations.forEach(function (rule) {
					rule.nodes.forEach(function (node) {
						body.appendChild(renderRuleNodeCard(rule, node));
					});
				});
			}

			if (results.incomplete.length) {
				const details = document.createElement('details');
				details.className = 'clariway-drawer__details';
				const sum = document.createElement('summary');
				sum.textContent = (cfg.i18n.manualReviewTitle || cfg.i18n.needsReview) + ' (' + iCount + ')';
				details.appendChild(sum);

				results.incomplete.forEach(function (rule) {
					rule.nodes.forEach(function (node) {
						details.appendChild(renderRuleNodeCard(rule, node));
					});
				});
				body.appendChild(details);
			}
		} catch (err) {
			body.textContent = 'Audit error: ' + err.message;
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		triggerEl = document.querySelector('#wp-admin-bar-clariway-quick-audit a');
		if (triggerEl) {
			triggerEl.addEventListener('click', function (e) {
				e.preventDefault();
				runAudit();
			});
		}
	});
})();
