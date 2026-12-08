export type Prettify<T> = {
	[K in keyof T]: T[K];
} & {};

export type colormagLocalized = {
	version: string;
	plugins: {
		'everest-forms/everest-forms.php': 'active' | 'inactive' | 'not-installed';
		'easy-mcp-ai/easy-mcp-ai.php': 'active' | 'inactive' | 'not-installed';
		'mcp-adapter/mcp-adapter.php': 'active' | 'inactive' | 'not-installed';
		'user-registration/user-registration.php':
			| 'active'
			| 'inactive'
			| 'not-installed';
		'learning-management-system/lms.php':
			| 'active'
			| 'inactive'
			| 'not-installed';
		'magazine-blocks/magazine-blocks.php':
			| 'active'
			| 'inactive'
			| 'not-installed';
		'themegrill-demo-importer/themegrill-demo-importer.php':
			| 'active'
			| 'inactive'
			| 'not-installed';
	};
	builder: boolean;
	demoUrl: string;
	demoImporter: 'active' | 'inactive';
	customizerUrl: string;
	dashboardLogo: string;
	enableWhiteLabel: boolean;
	themeName: string;
	adminUrl: string;
	themes: {
		zakra: 'active' | 'inactive' | 'not-installed';
		colormag: 'active' | 'inactive' | 'not-installed';
	};
	nonce: string;
	ajaxUrl: string;
	trackingEnabled?: boolean;
	trackingNonce?: string;
	ai: AiDashboardData;
};

export type AiAccess = 'off' | 'read' | 'change';

export type AiSettings = {
	enabled: boolean;
	theme_settings: AiAccess;
	content: AiAccess;
	ask_before_live: boolean;
};

export type AiConnection = {
	uuid: string;
	name: string;
	created: number;
	last_used: number;
};

export type AiDashboardData = {
	settings: AiSettings;
	abilitiesApi: boolean;
	wpVersion: string;
	appPasswords: boolean;
	serverEnabled: boolean;
	permalinks: boolean;
	pendingChange: string;
	serverName: string;
	siteName: string;
	connections: AiConnection[];
	urls: {
		adapterServer: string;
		permalinks: string;
	};
};

export type ChangelogsMap = Array<{
	version: string;
	date: string;
	changes: {
		[key: string]: Array<string>;
	};
}>;
