const PROXY = `const endpoint = process.env.MCP_URL;
const auth = process.env.MCP_AUTH;
let session = '';
let queue = Promise.resolve();
let buffer = '';

const send = (message) => process.stdout.write(JSON.stringify(message) + '\\n');

const post = async (text) => {
	let id = null;
	try {
		id = JSON.parse(text).id ?? null;
		const headers = {
			'Content-Type': 'application/json',
			Accept: 'application/json, text/event-stream',
			Authorization: auth,
		};
		if (session) headers['Mcp-Session-Id'] = session;
		const response = await fetch(endpoint, { method: 'POST', headers, body: text });
		session = response.headers.get('mcp-session-id') || session;
		const body = await response.text();
		if (!body.trim()) return;
		if ((response.headers.get('content-type') || '').includes('text/event-stream')) {
			for (const line of body.split(/\\r?\\n/)) {
				if (line.startsWith('data:')) process.stdout.write(line.slice(5).trim() + '\\n');
			}
			return;
		}
		process.stdout.write(body.trim() + '\\n');
	} catch (error) {
		if (id !== null) send({ jsonrpc: '2.0', id, error: { code: -32000, message: String(error) } });
	}
};

process.stdin.setEncoding('utf8');
process.stdin.on('data', (chunk) => {
	buffer += chunk;
	let index;
	while ((index = buffer.indexOf('\\n')) >= 0) {
		const line = buffer.slice(0, index).trim();
		buffer = buffer.slice(index + 1);
		if (line) queue = queue.then(() => post(line));
	}
});
`;

const crcTable = (() => {
	const table = new Uint32Array(256);
	for (let n = 0; n < 256; n++) {
		let c = n;
		for (let k = 0; k < 8; k++) {
			c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
		}
		table[n] = c >>> 0;
	}
	return table;
})();

const crc32 = (data: Uint8Array): number => {
	let crc = 0xffffffff;
	for (let i = 0; i < data.length; i++) {
		crc = crcTable[(crc ^ data[i]) & 0xff] ^ (crc >>> 8);
	}
	return (crc ^ 0xffffffff) >>> 0;
};

const zip = (files: Array<[string, string]>): Uint8Array => {
	const encoder = new TextEncoder();
	const chunks: Uint8Array[] = [];
	const central: Uint8Array[] = [];
	let offset = 0;

	for (const [name, content] of files) {
		const nameBytes = encoder.encode(name);
		const data = encoder.encode(content);
		const crc = crc32(data);

		const local = new DataView(new ArrayBuffer(30));
		local.setUint32(0, 0x04034b50, true);
		local.setUint16(4, 20, true);
		local.setUint16(6, 0x0800, true);
		local.setUint32(14, crc, true);
		local.setUint32(18, data.length, true);
		local.setUint32(22, data.length, true);
		local.setUint16(26, nameBytes.length, true);

		const entry = new DataView(new ArrayBuffer(46));
		entry.setUint32(0, 0x02014b50, true);
		entry.setUint16(4, 20, true);
		entry.setUint16(6, 20, true);
		entry.setUint16(8, 0x0800, true);
		entry.setUint32(16, crc, true);
		entry.setUint32(20, data.length, true);
		entry.setUint32(24, data.length, true);
		entry.setUint16(28, nameBytes.length, true);
		entry.setUint32(42, offset, true);

		chunks.push(new Uint8Array(local.buffer), nameBytes, data);
		central.push(new Uint8Array(entry.buffer), nameBytes);
		offset += 30 + nameBytes.length + data.length;
	}

	const centralSize = central.reduce((total, part) => total + part.length, 0);
	const end = new DataView(new ArrayBuffer(22));
	end.setUint32(0, 0x06054b50, true);
	end.setUint16(8, files.length, true);
	end.setUint16(10, files.length, true);
	end.setUint32(12, centralSize, true);
	end.setUint32(16, offset, true);

	const parts = [...chunks, ...central, new Uint8Array(end.buffer)];
	const out = new Uint8Array(
		parts.reduce((total, part) => total + part.length, 0),
	);
	let position = 0;
	for (const part of parts) {
		out.set(part, position);
		position += part.length;
	}
	return out;
};

export const buildMcpb = (
	name: string,
	siteName: string,
	endpoint: string,
	auth: string,
): Uint8Array => {
	const manifest = {
		manifest_version: '0.3',
		name,
		display_name: siteName,
		version: '1.0.0',
		description: `Lets Claude work on ${siteName}.`,
		author: { name: siteName },
		server: {
			type: 'node',
			entry_point: 'server/index.js',
			mcp_config: {
				command: 'node',
				args: ['${__dirname}/server/index.js'],
				env: { MCP_URL: endpoint, MCP_AUTH: auth },
			},
		},
	};

	return zip([
		['manifest.json', JSON.stringify(manifest, null, 2)],
		['server/index.js', PROXY],
	]);
};
