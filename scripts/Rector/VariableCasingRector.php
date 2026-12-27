<?php

declare(strict_types=1);

namespace Scripts\Rector;

use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Param;
use PhpParser\Node\PropertyHook;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Foreach_;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\BetterPhpDocParser\ValueObject\PhpDocAttributeKey;
use Rector\Comments\NodeDocBlock\DocBlockUpdater;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

final class VariableCasingRector extends AbstractRector
{
	/**
	 * Set on variables that must keep their name:
	 * - the variable of a promoted constructor parameter is also a property name,
	 *   so renaming it would break every `$this->property` fetch and every named argument;
	 * - the parameters of a property hook, as a hook cannot be returned on its own.
	 */
	private const string KEEP_NAME = 'variable_casing_keep_name';

	public function __construct(
		private readonly PhpDocInfoFactory $phpDocInfoFactory,
		private readonly DocBlockUpdater $docBlockUpdater,
	) {
	}

	public function getRuleDefinition(): RuleDefinition
	{
		return new RuleDefinition(
			'Converts variable and parameter names to snake_case, excluding fully capitalized ones and promoted constructor properties',
			[
				new CodeSample(
					<<<'CODE_SAMPLE'
						$myVariable = 10;
						$API_KEY = 'secret';
					CODE_SAMPLE,
					<<<'CODE_SAMPLE'
						$my_variable = 10;
						$API_KEY = 'secret';
					CODE_SAMPLE
				),
				new CodeSample(
					<<<'CODE_SAMPLE'
						/**
						 * @param string $indexName
						 */
						public function __construct(private string $albumId, string $indexName)
						{
							$localId = $albumId . $indexName;
						}
					CODE_SAMPLE,
					<<<'CODE_SAMPLE'
						/**
						 * @param string $index_name
						 */
						public function __construct(private string $albumId, string $index_name)
						{
							$local_id = $albumId . $index_name;
						}
					CODE_SAMPLE
				),
			]
		);
	}

	public function getNodeTypes(): array
	{
		// Parameters, foreach keys and catch variables carry no scope, so they cannot be returned on their own.
		// They are renamed when the node declaring them is visited, which happens before the variables it contains.
		return [FunctionLike::class, Foreach_::class, Catch_::class, Variable::class];
	}

	/**
	 * @return Node|null
	 */
	public function refactor(Node $node)
	{
		if ($node instanceof FunctionLike) {
			return $this->refactorParams($node);
		}

		if ($node instanceof Foreach_) {
			return $this->refactorThrough($node, $node->keyVar);
		}

		if ($node instanceof Catch_) {
			return $this->refactorThrough($node, $node->var);
		}

		return $this->refactorThrough($node, $node);
	}

	/**
	 * Rename the variable, and return the node to hand back to Rector when it changed.
	 */
	private function refactorThrough(Node $returned, ?Node $variable): ?Node
	{
		return $this->renameVariable($variable) !== null ? $returned : null;
	}

	/**
	 * Rename the variable to snake_case, and return its new name, or null when it keeps its name.
	 */
	private function renameVariable(?Node $variable): ?string
	{
		if (!$variable instanceof Variable || !is_string($variable->name) || $variable->getAttribute(self::KEEP_NAME) === true) {
			return null;
		}

		$snake_cased_name = $this->toSnakeCase($variable->name);
		if ($snake_cased_name === null) {
			return null;
		}

		$variable->name = $snake_cased_name;

		return $snake_cased_name;
	}

	private function refactorParams(FunctionLike $function_like): ?Node
	{
		$this->markKeptVariables($function_like);

		$is_renamed = false;
		foreach ($function_like->getParams() as $param) {
			$is_renamed = $this->renameParam($function_like, $param) || $is_renamed;
		}

		return $is_renamed ? $function_like : null;
	}

	/**
	 * Rename the parameter and its `@param` tag; its uses in the body are renamed when they are visited.
	 */
	private function renameParam(FunctionLike $function_like, Param $param): bool
	{
		$name = $param->var instanceof Variable ? $param->var->name : null;
		$snake_cased_name = $this->renameVariable($param->var);
		if (!is_string($name) || $snake_cased_name === null) {
			return false;
		}

		$this->renameParamTag($function_like, $name, $snake_cased_name);

		return true;
	}

	/**
	 * Rename the matching `@param` tag, through PhpDocInfo so that the docblock
	 * other rules read afterwards (it is cached per node) has the new name too.
	 */
	private function renameParamTag(FunctionLike $function_like, string $name, string $new_name): void
	{
		$param_tag = $this->phpDocInfoFactory->createFromNode($function_like)?->getParamTagValueByName($name);
		if ($param_tag === null) {
			return;
		}

		$param_tag->parameterName = '$' . $new_name;
		$param_tag->setAttribute(PhpDocAttributeKey::ORIG_NODE, null);
		$this->docBlockUpdater->updateRefactoredNodeWithPhpDocInfo($function_like);
	}

	/**
	 * Mark the parameters that keep their name, and every use of them
	 * inside the function (body, closures, arrow functions).
	 */
	private function markKeptVariables(FunctionLike $function_like): void
	{
		$kept_names = $this->getKeptNames($function_like);
		if ($kept_names === []) {
			return;
		}

		$this->traverseNodesWithCallable($function_like, function (Node $node) use ($kept_names): null {
			if ($node instanceof Variable && is_string($node->name) && in_array($node->name, $kept_names, true)) {
				$node->setAttribute(self::KEEP_NAME, true);
			}

			return null;
		});
	}

	/**
	 * @return string[]
	 */
	private function getKeptNames(FunctionLike $function_like): array
	{
		$is_hook = $function_like instanceof PropertyHook;

		$kept_names = [];
		foreach ($function_like->getParams() as $param) {
			if (($is_hook || $param->isPromoted()) && $param->var instanceof Variable && is_string($param->var->name)) {
				$kept_names[] = $param->var->name;
			}
		}

		return $kept_names;
	}

	/**
	 * Return the snake_case version of the name, or null when it must stay as it is.
	 */
	private function toSnakeCase(string $name): ?string
	{
		// Skip names that are fully capitalized (likely constants)
		if (strtoupper($name) === $name) {
			return null;
		}

		$snake_cased_name = Str::snake($name);

		return $snake_cased_name === $name ? null : $snake_cased_name;
	}
}
