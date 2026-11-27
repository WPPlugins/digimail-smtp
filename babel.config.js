// Classic JSX (createElement from @wordpress/element) so the screen also
// works on WordPress older than 6.6, which has no react-jsx-runtime script.
module.exports = ( api ) => {
	api.cache( true );
	return {
		presets: [ '@wordpress/babel-preset-default' ],
		plugins: [
			[ '@babel/plugin-transform-react-jsx', { runtime: 'classic', pragma: 'createElement', pragmaFrag: 'Fragment' } ],
		],
	};
};
