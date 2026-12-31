export default {
  branches: ['main'],
  preset: 'conventionalcommits',
  plugins: [
    '@semantic-release/commit-analyzer',
    [
      '@semantic-release/release-notes-generator',
      {
        writerOpts: { headerPartial, finalizeContext },
      },
    ],
    [
      '@semantic-release/changelog',
      {
        changelogTitle: '# Release notes',
      },
    ],
    [
      '@semantic-release/git',
      {
        assets: ['CHANGELOG.md'],
        message:
          'chore(release): ${nextRelease.version}\n\n${nextRelease.notes}',
      },
    ],
    '@semantic-release/github',
  ],
};

/**
 * Formats version headings as `## X.Y.Z - YYYY-MM-DD`, which Craft requires.
 */
function headerPartial({ version, date }) {
  return `## ${version} - ${date}`;
}

/**
 * Shows breaking changes as an alert below the version heading, instead of the
 * preset's `### ⚠ BREAKING CHANGES` section. Craft styles alerts in the Plugin
 * Store and the Updates utility, and expands updates that contain one.
 *
 * @see https://craftcms.com/docs/5.x/extend/changelogs-and-updates.html
 */
function finalizeContext(context) {
  const notes = context.noteGroups.flatMap((group) => group.notes);
  if (!notes.length) return context;

  const bullet = notes.length > 1 ? '* ' : '';
  const lines = notes.map(({ commit, text }) =>
    commit.scope ? `${bullet}**${commit.scope}:** ${text}` : `${bullet}${text}`,
  );
  const preamble = ['[!IMPORTANT]', ...lines].join('\n').replace(/^/gm, '> ');

  return { ...context, noteGroups: [], preamble };
}
