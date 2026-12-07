import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import React, { useState } from 'react';
import usePluginInstallActivate from '../../hook/usePluginInstallActivate';
import { COLORMAG_DASHBOARD_STORE } from '../../store';
import { AiAccess, AiSettings } from '../../types';
import { localized } from '../../utils/global';
import ConnectCard from './ConnectCard';

const ADAPTER = 'mcp-adapter/mcp-adapter.php';

const card =
	'p-6 bg-white rounded-lg shadow-sm border border-solid border-[#F4F4F4] mb-5';

const Toggle: React.FC<{
	checked: boolean;
	label: string;
	disabled?: boolean;
	onChange: (checked: boolean) => void;
}> = ({ checked, label, disabled, onChange }) => (
	<button
		type="button"
		role="switch"
		aria-checked={checked}
		aria-label={label}
		disabled={disabled}
		onClick={() => onChange(!checked)}
		className={`relative inline-flex items-center shrink-0 w-[38px] h-[22px] rounded-full border-none cursor-pointer p-0 transition-colors duration-200 disabled:opacity-50 ${checked ? 'bg-[#2563EB]' : 'bg-[#ccc]'}`}
	>
		<span
			className="absolute left-[3px] w-4 h-4 bg-white rounded-full transition-transform duration-200"
			style={{
				transform: checked
					? `translateX(${'rtl' === document.documentElement.dir ? -16 : 16}px)`
					: 'none',
			}}
		/>
	</button>
);

const AccessPicker: React.FC<{
	value: AiAccess;
	label: string;
	disabled?: boolean;
	onChange: (value: AiAccess) => void;
}> = ({ value, label, disabled, onChange }) => {
	const options: Array<[AiAccess, string]> = [
		['off', __('Off', 'colormag')],
		['read', __('Read', 'colormag')],
		['change', __('Read & write', 'colormag')],
	];

	return (
		<div
			role="radiogroup"
			aria-label={label}
			className="inline-flex shrink-0 p-[3px] rounded-md bg-[#F1F4FA]"
		>
			{options.map(([key, text]) => (
				<button
					key={key}
					type="button"
					role="radio"
					aria-checked={value === key}
					disabled={disabled}
					onClick={() => onChange(key)}
					className={`border-none rounded cursor-pointer px-3 py-[6px] text-[13px] disabled:cursor-not-allowed ${value === key ? 'bg-white text-[#2563EB] font-semibold shadow-sm' : 'bg-transparent text-[#555]'}`}
				>
					{text}
				</button>
			))}
		</div>
	);
};

const Row: React.FC<{
	title: string;
	description: string;
	children: React.ReactNode;
}> = ({ title, description, children }) => (
	<div className="flex items-center justify-between gap-6 py-4 border-0 border-t border-solid border-[#F0F0F0] first:border-t-0">
		<div>
			<h4 className="m-0 text-sm font-semibold text-[#383838]">{title}</h4>
			<p className="m-0 mt-1 text-[13px] text-[#6B6B6B]">{description}</p>
		</div>
		{children}
	</div>
);

const AiAssistant: React.FC = () => {
	const ai = localized.ai;
	const [settings, setSettings] = useState<AiSettings>(ai.settings);
	const [saving, setSaving] = useState(false);
	const [notice, setNotice] = useState('');
	const [busy, setBusy] = useState(false);
	const [checksOpen, setChecksOpen] = useState(false);

	const pluginsStatus = useSelect(
		(select) =>
			(
				select(COLORMAG_DASHBOARD_STORE) as any
			).getPluginsStatus() as typeof localized.plugins,
		[],
	);
	const { performPluginAction } = usePluginInstallActivate({ pluginsStatus });

	const adapterActive = 'active' === pluginsStatus[ADAPTER];

	const save = async (next: AiSettings) => {
		const previous = settings;
		setSettings(next);
		setSaving(true);
		setNotice('');
		try {
			await apiFetch({
				path: '/wp/v2/settings',
				method: 'POST',
				data: { colormag_ai_assistant: next },
			});
			setNotice(__('Saved.', 'colormag'));
		} catch (e) {
			setSettings(previous);
			setNotice(__('Could not save. Please try again.', 'colormag'));
		}
		setSaving(false);
	};

	const update = (patch: Partial<AiSettings>) =>
		save({ ...settings, ...patch });

	const installAdapter = async () => {
		setBusy(true);
		try {
			await performPluginAction(ADAPTER);
		} catch (e) {
			setNotice(
				__(
					'The plugin could not be installed. Try again from Plugins.',
					'colormag',
				),
			);
		}
		setBusy(false);
	};

	const checks: Array<{ ok: boolean; label: string; help?: React.ReactNode }> =
		[
			{
				ok: ai.abilitiesApi,
				label: __('WordPress 6.9 or newer', 'colormag'),
				help: sprintf(
					__(
						'This site runs WordPress %s. Update WordPress to use AI abilities.',
						'colormag',
					),
					ai.wpVersion,
				),
			},
			{
				ok: settings.enabled,
				label: __('AI Assistant is switched on', 'colormag'),
			},
			{
				ok: 'off' !== settings.theme_settings || 'off' !== settings.content,
				label: __('The AI can reach at least one area', 'colormag'),
			},
			{
				ok: adapterActive,
				label: __('MCP Adapter plugin is active', 'colormag'),
				help: __('Install it below.', 'colormag'),
			},
			{
				ok: ai.permalinks,
				label: __('Permalinks are not "Plain"', 'colormag'),
				help: (
					<a href={ai.urls.permalinks} className="text-[#2563EB]">
						{__('Open Permalinks settings', 'colormag')}
					</a>
				),
			},
			{
				ok: ai.appPasswords,
				label: __('Application passwords are allowed', 'colormag'),
				help: __(
					'They need https. A host or security plugin may also turn them off.',
					'colormag',
				),
			},
		];
	const failing = checks.filter((check) => !check.ok).length;

	return (
		<div className="lg:flex gap-5 flex-col lg:flex-row">
			<div className="lg:basis-7/12 basis-full">
				<div className={card}>
					<div className="flex items-start justify-between gap-6">
						<div>
							<h2 className="m-0 text-xl font-semibold text-[#383838]">
								{__('AI Assistant', 'colormag')}
							</h2>
							<p className="m-0 mt-2 text-sm text-[#6B6B6B]">
								{__(
									'Let AI apps like Claude work on this site. They can only do what you allow below. Off until you turn it on.',
									'colormag',
								)}
							</p>
						</div>
						<Toggle
							checked={settings.enabled}
							label={__('Enable AI Assistant', 'colormag')}
							disabled={saving}
							onChange={(enabled) => update({ enabled })}
						/>
					</div>
					{notice && (
						<p role="status" className="m-0 mt-3 text-[13px] text-[#6B6B6B]">
							{notice}
						</p>
					)}
				</div>

				{ai.pendingChange && (
					<div className="p-4 mb-5 rounded-lg border border-solid border-[#F5C24C] bg-[#FFF8E6] flex items-center justify-between gap-4">
						<span className="text-sm text-[#5C4300]">
							{__(
								'The AI has changes waiting for you. Nothing is live until you publish them.',
								'colormag',
							)}
						</span>
						<a
							href={ai.pendingChange}
							className="text-[13px] font-semibold text-[#2563EB] whitespace-nowrap"
						>
							{__('Review and publish', 'colormag')}
						</a>
					</div>
				)}

				<div className={`${card} ${settings.enabled ? '' : 'opacity-60'}`}>
					<h3 className="m-0 mb-2 text-base font-semibold text-[#383838]">
						{__('What can the AI do?', 'colormag')}
					</h3>
					<Row
						title={__('Theme settings', 'colormag')}
						description={__(
							'Everything in Appearance → Customize: colours, fonts, layouts, site title and icon, homepage, menus, widgets and Additional CSS.',
							'colormag',
						)}
					>
						<AccessPicker
							label={__('Theme settings', 'colormag')}
							value={settings.theme_settings}
							disabled={saving || !settings.enabled}
							onChange={(theme_settings) => update({ theme_settings })}
						/>
					</Row>
					<Row
						title={__('Pages and posts', 'colormag')}
						description={__(
							'New items are always drafts. Published items are never changed or deleted.',
							'colormag',
						)}
					>
						<AccessPicker
							label={__('Pages and posts', 'colormag')}
							value={settings.content}
							disabled={saving || !settings.enabled}
							onChange={(content) => update({ content })}
						/>
					</Row>
					<Row
						title={__('Ask me before anything goes live', 'colormag')}
						description={__(
							'Theme changes wait as a Customizer preview until you press Publish. Site title, icon, homepage and Additional CSS always wait for you.',
							'colormag',
						)}
					>
						<Toggle
							checked={settings.ask_before_live}
							label={__('Ask me before anything goes live', 'colormag')}
							disabled={saving || !settings.enabled}
							onChange={(ask_before_live) => update({ ask_before_live })}
						/>
					</Row>
				</div>
			</div>

			<div className="lg:basis-5/12 basis-full">
				<div className={card}>
					<div className="flex items-center justify-between gap-4">
						<h3 className="m-0 text-base font-semibold text-[#383838]">
							{__('Site checks', 'colormag')}
						</h3>
						<button
							type="button"
							aria-expanded={checksOpen}
							onClick={() => setChecksOpen(!checksOpen)}
							className={`border-none rounded-full px-3 py-1 text-[13px] font-semibold cursor-pointer ${failing ? 'bg-[#FDECEA] text-[#B42318]' : 'bg-[#E3F5EB] text-[#0A7A44]'}`}
						>
							{failing
								? sprintf(
										/* translators: %d: number of failing checks. */
										_n(
											'%d thing needs attention',
											'%d things need attention',
											failing,
											'colormag',
										),
										failing,
									)
								: __('Your site is ready', 'colormag')}
						</button>
					</div>
					{(checksOpen || failing > 0) && (
						<ul className="m-0 mt-4 p-0 list-none flex flex-col gap-3">
							{checks.map((check) => (
								<li key={check.label} className="m-0 flex gap-2 text-sm">
									<span
										aria-hidden="true"
										className={`font-bold ${check.ok ? 'text-[#0A7A44]' : 'text-[#B42318]'}`}
									>
										{check.ok ? '✓' : '✕'}
									</span>
									<span>
										<span className="text-[#383838]">{check.label}</span>
										<span className="sr-only">
											{check.ok
												? __('(passed)', 'colormag')
												: __('(needs attention)', 'colormag')}
										</span>
										{!check.ok && check.help && (
											<span className="block mt-1 text-[13px] text-[#6B6B6B]">
												{check.help}
											</span>
										)}
									</span>
								</li>
							))}
						</ul>
					)}
				</div>

				<ConnectCard
					ai={ai}
					card={card}
					enabled={settings.enabled}
					adapterActive={adapterActive}
					adapterButton={
						<button
							type="button"
							disabled={busy}
							onClick={installAdapter}
							className="border border-solid border-[#2563EB] bg-[#2563EB] text-white rounded-md px-4 py-2 text-[13px] font-semibold cursor-pointer disabled:opacity-60"
						>
							{busy
								? __('Working...', 'colormag')
								: 'inactive' === pluginsStatus[ADAPTER]
									? __('Activate MCP Adapter', 'colormag')
									: __('Install MCP Adapter', 'colormag')}
						</button>
					}
				/>
			</div>
		</div>
	);
};

export default AiAssistant;
