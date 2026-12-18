<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Console\Command;

use ICC\HomeBestSellers\Model\RankingBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rebuilds the best-seller ranking snapshot on demand: `bin/magento icc:bestsellers:rebuild [--store=<code|id>]`.
 */
class RebuildCommand extends Command
{
    private const OPTION_STORE = 'store';

    /**
     * @var RankingBuilder
     */
    private $rankingBuilder;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @param RankingBuilder $rankingBuilder
     * @param StoreManagerInterface $storeManager
     * @param string|null $name
     */
    public function __construct(
        RankingBuilder $rankingBuilder,
        StoreManagerInterface $storeManager,
        ?string $name = null
    ) {
        $this->rankingBuilder = $rankingBuilder;
        $this->storeManager = $storeManager;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('icc:bestsellers:rebuild')
            ->setDescription('Rebuild the home page best sellers ranking snapshot')
            ->addOption(
                self::OPTION_STORE,
                null,
                InputOption::VALUE_REQUIRED,
                'Store view code or ID to rebuild (default: all store views)'
            );
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $storeId = null;
        $store = $input->getOption(self::OPTION_STORE);
        if ($store !== null && $store !== '') {
            try {
                $storeId = (int)$this->storeManager->getStore($store)->getId();
            } catch (NoSuchEntityException $e) {
                $output->writeln('<error>Unknown store view: ' . $this->sanitize((string)$store) . '</error>');
                return Command::FAILURE;
            }
        }

        $failed = false;
        foreach ($this->rankingBuilder->rebuild($storeId) as $result) {
            if ($result['error'] !== null) {
                $failed = true;
                $output->writeln(sprintf('<error>%s: %s</error>', $result['code'], $result['error']));
                continue;
            }
            $output->writeln(
                sprintf(
                    '%s: %d products ranked (%d from the last 30 days, %d from all-time sales)',
                    $result['code'],
                    $result['recent'] + $result['all_time'],
                    $result['recent'],
                    $result['all_time']
                )
            );
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Strip console formatting tags from user-provided text before echoing it.
     *
     * @param string $value
     * @return string
     */
    private function sanitize(string $value): string
    {
        return \Symfony\Component\Console\Formatter\OutputFormatter::escape($value);
    }
}
