import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import React, { useMemo, useState } from 'react';
import { AiConnection, AiDashboardData } from '../../types';
import { buildMcpb } from './mcpbBundle';

type AppKey = 'claude' | 'codex' | 'cursor' | 'vscode' | 'other';

type Generated = {
	login: string;
	password: string;
	endpoint: string;
	connections: AiConnection[];
};

type Snippet = { title?: string; hint: string; text: string };

const APPS: Array<[AppKey, string]> = [
	['claude', 'Claude'],
	['codex', 'Codex'],
	['cursor', 'Cursor'],
	['vscode', 'VS Code'],
	['other', __('Other', 'colormag')],
];

const copyText = async (text: string): Promise<boolean> => {
	if (navigator.clipboard && window.isSecureContext) {
		try {
			await navigator.clipboard.writeText(text);

			return true;
		} catch (e) {
			// Fall through to the older method.
		}
	}

	const area = document.createElement('textarea');
	area.value = text;
	area.setAttribute('readonly', '');
	area.style.position = 'fixed';
	area.style.opacity = '0';
	document.body.appendChild(area);
	area.select();

	let ok = false;
	try {
		ok = document.execCommand('copy');
	} catch (e) {
		ok = false;
	}
	document.body.removeChild(area);

	return ok;
};

const CopyButton: React.FC<{ text: string }> = ({ text }) => {
	const [state, setState] = useState<'idle' | 'copied' | 'failed'>('idle');

	return (
		<button
			type="button"
			onClick={async () => {
				setState((await copyText(text)) ? 'copied' : 'failed');
				setTimeout(() => setState('idle'), 3000);
			}}
			className="shrink-0 border border-solid border-[#2563EB] bg-white text-[#2563EB] rounded px-3 py-1 text-[12px] font-semibold cursor-pointer"
		>
			{'copied' === state && __('Copied', 'colormag')}
			{'failed' === state && __('Select and copy by hand', 'colormag')}
			{'idle' === state && __('Copy', 'colormag')}
		</button>
	);
};

const CodeBox: React.FC<{ text: string }> = ({ text }) => (
	<div className="relative">
		<pre className="m-0 p-3 pr-20 text-[12px] leading-5 whitespace-pre-wrap break-all bg-[#F6F7F9] border border-solid border-[#E5E7EB] rounded">
			{text}
		</pre>
		<div className="absolute top-2 right-2">
			<CopyButton text={text} />
		</div>
	</div>
);

const snippetsFor = (
	app: AppKey,
	result: Generated,
	serverName: string,
): Snippet[] => {
	const name = serverName || 'my-site';
	const code = btoa(`${result.login}:${result.password}`);
	const auth = `Basic ${code}`;
	const json = (value: object) => JSON.stringify(value, null, 2);

	if ('claude' === app) {
		return [
			{
				title: __('Claude Code', 'colormag'),
				hint: __('Paste this command into your terminal.', 'colormag'),
				text: `claude mcp add --transport http --scope user ${name} "${result.endpoint}" --header "Authorization: ${auth}"`,
			},
			{
				title: __('Claude Desktop', 'colormag'),
				hint: __(
					'Add this to claude_desktop_config.json (Settings → Developer → Edit Config), then restart Claude Desktop. Needs Node.js.',
					'colormag',
				),
				text: json({
					mcpServers: {
						[name]: {
							command: 'npx',
							args: [
								'-y',
								'mcp-remote',
								result.endpoint,
								'--header',
								'Authorization:${COLORMAG_AI_AUTH}',
							],
							env: { COLORMAG_AI_AUTH: auth },
						},
					},
				}),
			},
		];
	}

	if ('codex' === app) {
		return [
			{
				hint: __(
					'Add this to ~/.codex/config.toml, then restart Codex.',
					'colormag',
				),
				text: `[mcp_servers.${name}]\nurl = "${result.endpoint}"\nhttp_headers = { Authorization = "${auth}" }`,
			},
		];
	}

	if ('vscode' === app) {
		return [
			{
				hint: __(
					'Or add this to .vscode/mcp.json, or run MCP: Add Server from the Command Palette.',
					'colormag',
				),
				text: json({
					servers: {
						[name]: {
							type: 'http',
							url: result.endpoint,
							headers: { Authorization: auth },
						},
					},
				}),
			},
		];
	}

	if ('cursor' === app) {
		return [
			{
				hint: __(
					'Or add this to ~/.cursor/mcp.json (or Settings → MCP), then reload Cursor.',
					'colormag',
				),
				text: json({
					mcpServers: {
						[name]: {
							url: result.endpoint,
							headers: { Authorization: auth },
						},
					},
				}),
			},
		];
	}

	return [
		{
			hint: __(
				'Paste this into any AI app that can add an MCP server. It asks the app to set itself up.',
				'colormag',
			),
			text: `Add an MCP server to your configuration. Name: ${name}. Type: HTTP. URL: ${result.endpoint}. Header: Authorization: ${auth}. Then list this site's theme settings to check it works.`,
		},
	];
};

const deepLinkFor = (
	app: AppKey,
	result: Generated,
	serverName: string,
): string => {
	const name = serverName || 'my-site';
	const headers = {
		Authorization: `Basic ${btoa(`${result.login}:${result.password}`)}`,
	};

	if ('cursor' === app) {
		const config = btoa(JSON.stringify({ url: result.endpoint, headers }));

		return `cursor://anysphere.cursor-deeplink/mcp/install?name=${encodeURIComponent(name)}&config=${encodeURIComponent(config)}`;
	}

	if ('vscode' === app) {
		return `vscode:mcp/install?${encodeURIComponent(
			JSON.stringify({ name, type: 'http', url: result.endpoint, headers }),
		)}`;
	}

	return '';
};

const formatDate = (timestamp: number) =>
	timestamp
		? new Date(timestamp * 1000).toLocaleDateString()
		: __('Never', 'colormag');

const ConnectCard: React.FC<{
	ai: AiDashboardData;
	prepare: () => Promise<void>;
	card: string;
}> = ({ ai, prepare, card }) => {
	const [app, setApp] = useState<AppKey>('claude');
	const [manual, setManual] = useState(false);
	const [working, setWorking] = useState(false);
	const [error, setError] = useState('');
	const [result, setResult] = useState<Generated | null>(null);
	const [connections, setConnections] = useState<AiConnection[]>(
		ai.connections,
	);

	const ready =
		ai.appPasswords && ai.abilitiesApi && ai.permalinks && ai.serverEnabled;

	const bundleUrl = useMemo(
		() =>
			result
				? URL.createObjectURL(
						new Blob(
							[
								buildMcpb(
									ai.serverName || 'my-site',
									ai.siteName,
									result.endpoint,
									`Basic ${btoa(`${result.login}:${result.password}`)}`,
								) as BlobPart,
							],
							{ type: 'application/octet-stream' },
						),
					)
				: '',
		[result, ai.serverName, ai.siteName],
	);

	const generate = async () => {
		if (
			connections.length > 0 &&
			!window.confirm(
				__(
					'Reset the password? Apps using the old one will stop working until you connect them again.',
					'colormag',
				),
			)
		) {
			return;
		}

		setWorking(true);
		setError('');
		try {
			await prepare();

			if (connections.length > 0) {
				await apiFetch({
					path: '/colormag/v1/ai/connections?uuid=',
					method: 'DELETE',
				});
			}

			const created = (await apiFetch({
				path: '/colormag/v1/ai/connections',
				method: 'POST',
				data: { app: __('All apps', 'colormag') },
			})) as Generated;
			setResult(created);
			setConnections(created.connections);
		} catch (e: any) {
			setError(
				e?.message || __('Could not create the connection.', 'colormag'),
			);
		}
		setWorking(false);
	};

	const remove = async (uuid = '') => {
		setWorking(true);
		setError('');
		try {
			const left = (await apiFetch({
				path: `/colormag/v1/ai/connections?uuid=${encodeURIComponent(uuid)}`,
				method: 'DELETE',
			})) as AiConnection[];
			setConnections(left);
			if (!uuid) {
				setResult(null);
			}
		} catch (e: any) {
			setError(
				e?.message || __('Could not remove the connection.', 'colormag'),
			);
		}
		setWorking(false);
	};

	const manualButton = (
		<button
			type="button"
			aria-expanded={manual}
			onClick={() => setManual(!manual)}
			className="border-none bg-transparent p-0 text-[13px] text-[#2563EB] cursor-pointer hover:underline hover:text-[#1D4ED8]"
		>
			{__('Prefer manual configuration?', 'colormag')}
		</button>
	);

	return (
		<div className={card}>
			<h3 className="m-0 text-base font-semibold text-[#383838]">
				{__('Connect an AI app', 'colormag')}
			</h3>
			<p className="m-0 mt-1 text-[13px] text-[#6B6B6B]">
				{__(
					'Uses the official MCP Adapter plugin from WordPress.org.',
					'colormag',
				)}
			</p>

			{
				<>
					<div
						role="tablist"
						aria-label={__('AI app', 'colormag')}
						className="flex w-fit mx-auto my-5 p-[3px] rounded-full bg-[#F1F4FA]"
					>
						{APPS.map(([key, label]) => (
							<button
								key={key}
								type="button"
								role="tab"
								aria-selected={app === key}
								onClick={() => setApp(key)}
								className={`border-none rounded-full cursor-pointer px-4 py-[6px] text-[13px] ${app === key ? 'bg-[#2563EB] text-white font-semibold' : 'bg-transparent text-[#555]'}`}
							>
								{label}
							</button>
						))}
					</div>

					<p className="m-0 mb-4 text-[13px] text-[#6B6B6B]">
						{__(
							'One password for all your AI apps. Removing it disconnects all of them. If a device is lost, reset the password and connect your apps again.',
							'colormag',
						)}
					</p>

					{result ? (
						<div className="flex flex-col gap-4">
							<p className="m-0 p-3 rounded bg-[#FFF8E6] text-[13px] text-[#5C4300]">
								{__(
									'Copy this now. The password is shown only once and stays here until you reload the page.',
									'colormag',
								)}
							</p>
							{'claude' === app && (
								<div>
									<a
										href={bundleUrl}
										download={`${ai.serverName || 'my-site'}.mcpb`}
										className="inline-block border border-solid border-[#2563EB] bg-[#2563EB] text-white hover:text-white focus:text-white active:text-white visited:text-white no-underline rounded-md px-5 py-2 text-[13px] font-semibold"
									>
										{__('Download for Claude Desktop', 'colormag')}
									</a>
									<p className="m-0 mt-2 text-[13px] text-[#6B6B6B]">
										{__(
											'Open the downloaded file and choose Install in Claude Desktop. It contains your password, so keep it private.',
											'colormag',
										)}
									</p>
								</div>
							)}
							{deepLinkFor(app, result, ai.serverName) && (
								<div>
									<a
										href={deepLinkFor(app, result, ai.serverName)}
										className="inline-block border border-solid border-[#2563EB] bg-[#2563EB] text-white hover:text-white focus:text-white active:text-white visited:text-white no-underline rounded-md px-5 py-2 text-[13px] font-semibold"
									>
										{'cursor' === app
											? __('Add to Cursor', 'colormag')
											: __('Add to VS Code', 'colormag')}
									</a>
									<p className="m-0 mt-2 text-[13px] text-[#6B6B6B]">
										{__(
											'Opens the app and adds the connection for you. Your browser asks first.',
											'colormag',
										)}
									</p>
								</div>
							)}
							{snippetsFor(app, result, ai.serverName).map((snippet) => (
								<div key={snippet.text}>
									{snippet.title && (
										<h4 className="m-0 mb-1 text-sm font-semibold text-[#383838]">
											{snippet.title}
										</h4>
									)}
									<p className="m-0 mb-2 text-[13px] text-[#6B6B6B]">
										{snippet.hint}
									</p>
									<CodeBox text={snippet.text} />
								</div>
							))}
							<div>{manualButton}</div>
						</div>
					) : (
						<>
							<p className="m-0 text-[13px] text-[#383838]">
								{__(
									'Connect switches the AI Assistant on, installs MCP Adapter if needed and creates a user and an application password for this site, just for the AI. It cannot publish, delete or change admin settings.',
									'colormag',
								)}
							</p>
							<div className="flex items-center gap-4 mt-4">
								<button
									type="button"
									disabled={!ready || working}
									onClick={generate}
									className="border border-solid border-[#2563EB] bg-[#2563EB] text-white rounded-md px-5 py-2 text-[13px] font-semibold cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
								>
									{working
										? __('Working...', 'colormag')
										: connections.length > 0
											? __('Reset password', 'colormag')
											: __('Connect', 'colormag')}
								</button>
								{manualButton}
							</div>
						</>
					)}

					{manual && (
						<dl className="m-0 mt-5 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-[13px] items-center">
							<dt className="text-[#6B6B6B]">{__('Address', 'colormag')}</dt>
							<dd className="m-0 flex items-center gap-2 min-w-0">
								<code className="truncate">{ai.urls.adapterServer}</code>
								<CopyButton text={ai.urls.adapterServer} />
							</dd>
							<dt className="text-[#6B6B6B]">{__('Type', 'colormag')}</dt>
							<dd className="m-0">
								{__('HTTP, with Basic authentication', 'colormag')}
							</dd>
							<dt className="text-[#6B6B6B]">{__('Username', 'colormag')}</dt>
							<dd className="m-0">
								{result ? (
									<code>{result.login}</code>
								) : (
									__('Shown after you connect', 'colormag')
								)}
							</dd>
							<dt className="text-[#6B6B6B]">{__('Password', 'colormag')}</dt>
							<dd className="m-0 flex items-center gap-2">
								{result ? (
									<>
										<code>{result.password}</code>
										<CopyButton text={result.password} />
									</>
								) : (
									__('Shown after you connect', 'colormag')
								)}
							</dd>
						</dl>
					)}

					{error && (
						<p role="alert" className="m-0 mt-3 text-[13px] text-[#B42318]">
							{error}
						</p>
					)}

					{connections.length > 0 && (
						<div className="mt-6 pt-4 border-0 border-t border-solid border-[#F0F0F0]">
							<div className="flex items-center justify-between mb-2">
								<h4 className="m-0 text-sm font-semibold text-[#383838]">
									{__('Connected apps', 'colormag')}
								</h4>
								{connections.length > 1 && (
									<button
										type="button"
										disabled={working}
										onClick={() =>
											window.confirm(
												__(
													'Remove all connections? Apps using them will stop working.',
													'colormag',
												),
											) && remove()
										}
										className="border-none bg-transparent p-0 text-[13px] text-[#B42318] cursor-pointer hover:underline hover:text-[#8E1B12]"
									>
										{__('Remove all', 'colormag')}
									</button>
								)}
							</div>
							<ul className="m-0 p-0 list-none">
								{connections.map((item) => (
									<li
										key={item.uuid}
										className="m-0 py-2 flex items-center justify-between gap-4 text-[13px] border-0 border-t border-solid border-[#F6F6F6] first:border-t-0"
									>
										<span>
											<span className="font-semibold text-[#383838]">
												{item.name}
											</span>
											<span className="ml-2 text-[#6B6B6B]">
												{sprintf(
													/* translators: 1: date created, 2: date last used. */
													__('Created %1$s · Last used %2$s', 'colormag'),
													formatDate(item.created),
													formatDate(item.last_used),
												)}
											</span>
										</span>
										<button
											type="button"
											disabled={working}
											onClick={() => remove(item.uuid)}
											className="border-none bg-transparent p-0 text-[13px] text-[#B42318] cursor-pointer hover:underline hover:text-[#8E1B12]"
										>
											{__('Remove', 'colormag')}
										</button>
									</li>
								))}
							</ul>
						</div>
					)}
				</>
			}
		</div>
	);
};

export default ConnectCard;
